<?php

declare(strict_types=1);

namespace App\Services\Cash;

use App\Enums\CashMovementType;
use App\Enums\CashRegisterStatus;
use App\Enums\PaymentDirection;
use App\Enums\PaymentMethod;
use App\Enums\PaymentTargetType;
use App\Exceptions\CashRegisterException;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Payment;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Branch-isolated standard petty cash register engine (R-BR-01 / R-FIN-01..02 / R-TECH-03 / CA-08B-01).
 *
 * Guarantees:
 * - At most one open register per branch enforced via SELECT ... FOR UPDATE and DB UNIQUE(open_branch_lock).
 * - Automatic cash ledger postings for every PaymentMethod::Cash payment, refund, or void reversal.
 * - Strict backend rejection (422/403) when attempting cash payments without an open register or movements on a closed register.
 * - Exact brick/math arithmetic for expected balance and audited closing discrepancy.
 */
final readonly class CashRegisterService
{
    public function __construct(
        private BranchContext $branchContext,
        private DecimalCalculator $calculator,
        private AuditLogger $auditLogger,
    ) {}

    public function findOpenRegisterForBranch(int $branchId): ?CashRegister
    {
        return CashRegister::query()
            ->withoutBranchScope()
            ->where('branch_id', $branchId)
            ->where('status', CashRegisterStatus::Open->value)
            ->first();
    }

    /**
     * Opens a new petty cash register turn for the active (or explicit) branch.
     */
    public function openRegister(
        User $actor,
        string $openingAmount,
        ?string $notes = null,
        ?int $explicitBranchId = null,
    ): CashRegister {
        $branchId = $explicitBranchId ?? $this->branchContext->requireBranchId();
        $normalizedOpening = $this->calculator->roundTotal($openingAmount);

        if ($this->calculator->isNegative($normalizedOpening)) {
            throw ValidationException::withMessages([
                'opening_amount' => 'El monto inicial de apertura no puede ser negativo.',
            ]);
        }

        return DB::transaction(function () use ($actor, $branchId, $normalizedOpening, $notes): CashRegister {
            $existingOpen = CashRegister::query()
                ->withoutBranchScope()
                ->where('branch_id', $branchId)
                ->where('status', CashRegisterStatus::Open->value)
                ->lockForUpdate()
                ->first();

            if ($existingOpen instanceof CashRegister) {
                throw ValidationException::withMessages([
                    'cash_register' => CashRegisterException::alreadyOpen($existingOpen->register_code)->getMessage(),
                ]);
            }

            $register = CashRegister::query()->create([
                'branch_id' => $branchId,
                'register_code' => $this->generateRegisterCode($branchId),
                'status' => CashRegisterStatus::Open,
                'opened_by' => $actor->id,
                'opened_at' => now(),
                'opening_amount' => $normalizedOpening,
                'opening_notes' => $this->nullableTrim($notes),
            ]);

            $this->auditLogger->log(
                logName: 'cash_registers',
                event: 'cash_register_opened',
                description: "Caja {$register->register_code} abierta con monto inicial S/ {$register->opening_amount}.",
                subject: $register,
                causer: $actor,
                properties: [
                    'register_code' => $register->register_code,
                    'opening_amount' => $register->opening_amount,
                    'opening_notes' => $register->opening_notes,
                ],
                branchId: $branchId,
            );

            return $register->load(['branch', 'openedBy']);
        });
    }

    /**
     * Locks and returns the branch's currently open cash register inside an active DB transaction.
     * Throws ValidationException (422) if no cash register is open (CA-08B-01).
     */
    public function requireOpenRegisterForBranch(int $branchId, string $errorField = 'payment_method'): CashRegister
    {
        $openRegister = CashRegister::query()
            ->withoutBranchScope()
            ->where('branch_id', $branchId)
            ->where('status', CashRegisterStatus::Open->value)
            ->lockForUpdate()
            ->first();

        if (! $openRegister instanceof CashRegister) {
            throw ValidationException::withMessages([
                $errorField => CashRegisterException::noOpenRegister()->getMessage(),
            ]);
        }

        return $openRegister;
    }

    /**
     * Posts an automatic cash movement linked 1:1 with a PaymentMethod::Cash payment inside an active transaction.
     */
    public function recordPaymentCashMovement(User $actor, Payment $payment): ?CashMovement
    {
        if ($payment->payment_method !== PaymentMethod::Cash) {
            return null;
        }

        $openRegister = $this->requireOpenRegisterForBranch($payment->branch_id, 'payment_method');

        $movementType = match ($payment->target_type) {
            PaymentTargetType::CustomerReceipt => CashMovementType::CustomerCashIn,
            PaymentTargetType::SupplierPayment => CashMovementType::SupplierCashOut,
            PaymentTargetType::CustomerRefund => CashMovementType::CustomerRefundOut,
        };

        if ($payment->direction === PaymentDirection::Out) {
            $summary = $this->summarizeRegister($openRegister);
            if ($this->calculator->isGreaterThan($payment->amount_pen, $summary['expected_balance'])) {
                throw ValidationException::withMessages([
                    'amount' => CashRegisterException::insufficientCashBalance(
                        $summary['expected_balance'],
                        $payment->amount_pen,
                    )->getMessage(),
                ]);
            }
        }

        $concept = match ($payment->target_type) {
            PaymentTargetType::CustomerReceipt => "Cobro en efectivo {$payment->payment_code}",
            PaymentTargetType::SupplierPayment => "Abono a proveedor en efectivo {$payment->payment_code}",
            PaymentTargetType::CustomerRefund => "Reembolso en efectivo {$payment->payment_code}",
        };

        return CashMovement::query()->create([
            'branch_id' => $payment->branch_id,
            'cash_register_id' => $openRegister->id,
            'payment_id' => $payment->id,
            'direction' => $payment->direction,
            'movement_type' => $movementType,
            'amount' => $payment->amount_pen,
            'concept' => $concept,
            'reference_document' => $payment->payment_code,
            'notes' => $payment->notes,
            'recorded_by' => $actor->id,
            'occurred_at' => $payment->paid_at,
        ]);
    }

    /**
     * Records an automatic reversal movement when an active Cash payment is voided (requires an open register in the branch).
     */
    public function recordPaymentVoidReversal(User $actor, Payment $payment, string $reason): ?CashMovement
    {
        if ($payment->payment_method !== PaymentMethod::Cash) {
            return null;
        }

        $openRegister = $this->requireOpenRegisterForBranch($payment->branch_id, 'payment');
        $reversalDirection = $payment->direction === PaymentDirection::In
            ? PaymentDirection::Out
            : PaymentDirection::In;

        if ($reversalDirection === PaymentDirection::Out) {
            $summary = $this->summarizeRegister($openRegister);
            if ($this->calculator->isGreaterThan($payment->amount_pen, $summary['expected_balance'])) {
                throw ValidationException::withMessages([
                    'payment' => CashRegisterException::insufficientCashBalance(
                        $summary['expected_balance'],
                        $payment->amount_pen,
                    )->getMessage(),
                ]);
            }
        }

        return CashMovement::query()->create([
            'branch_id' => $payment->branch_id,
            'cash_register_id' => $openRegister->id,
            'payment_id' => $payment->id,
            'direction' => $reversalDirection,
            'movement_type' => CashMovementType::PaymentVoidReversal,
            'amount' => $payment->amount_pen,
            'concept' => "Reversión por anulación de pago {$payment->payment_code}",
            'reference_document' => $payment->payment_code,
            'notes' => trim($reason),
            'recorded_by' => $actor->id,
            'occurred_at' => now(),
        ]);
    }

    /**
     * Records an audited manual cash inflow or outflow with mandatory concept and supporting document (CA-08B-01).
     *
     * @param  array<string, mixed>  $data
     */
    public function recordManualMovement(
        User $actor,
        CashRegister $cashRegister,
        array $data,
        ?int $explicitBranchId = null,
    ): CashMovement {
        $branchId = $explicitBranchId ?? $this->branchContext->requireBranchId();

        if ($cashRegister->branch_id !== $branchId) {
            throw new AuthorizationException(CashRegisterException::crossBranchAccess()->getMessage());
        }

        $direction = PaymentDirection::from((string) ($data['direction'] ?? ''));
        $amount = $this->calculator->roundTotal((string) ($data['amount'] ?? '0'));

        if (! $this->calculator->isPositive($amount)) {
            throw ValidationException::withMessages([
                'amount' => 'El monto del movimiento manual debe ser mayor a cero.',
            ]);
        }

        $concept = trim((string) ($data['concept'] ?? ''));
        if (mb_strlen($concept) < 5) {
            throw ValidationException::withMessages([
                'concept' => 'Debes detallar el concepto del movimiento (mínimo 5 caracteres).',
            ]);
        }

        $referenceDocument = $this->nullableTrim($data['reference_document'] ?? null);
        if ($referenceDocument === null || mb_strlen($referenceDocument) < 2) {
            throw ValidationException::withMessages([
                'reference_document' => 'Debes indicar el número o detalle de sustento del movimiento manual.',
            ]);
        }

        return DB::transaction(function () use ($actor, $cashRegister, $branchId, $direction, $amount, $concept, $referenceDocument, $data): CashMovement {
            $locked = CashRegister::query()
                ->withoutBranchScope()
                ->whereKey($cashRegister->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->branch_id !== $branchId) {
                throw new AuthorizationException(CashRegisterException::crossBranchAccess()->getMessage());
            }

            if (! $locked->isOpen()) {
                throw ValidationException::withMessages([
                    'cash_register' => CashRegisterException::registerClosed($locked->register_code)->getMessage(),
                ]);
            }

            if ($direction === PaymentDirection::Out) {
                $summary = $this->summarizeRegister($locked);
                if ($this->calculator->isGreaterThan($amount, $summary['expected_balance'])) {
                    throw ValidationException::withMessages([
                        'amount' => CashRegisterException::insufficientCashBalance(
                            $summary['expected_balance'],
                            $amount,
                        )->getMessage(),
                    ]);
                }
            }

            $movementType = $direction === PaymentDirection::In
                ? CashMovementType::ManualIn
                : CashMovementType::ManualOut;

            $movement = CashMovement::query()->create([
                'branch_id' => $locked->branch_id,
                'cash_register_id' => $locked->id,
                'payment_id' => null,
                'direction' => $direction,
                'movement_type' => $movementType,
                'amount' => $amount,
                'concept' => $concept,
                'reference_document' => $referenceDocument,
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'recorded_by' => $actor->id,
                'occurred_at' => now(),
            ]);

            $this->auditLogger->log(
                logName: 'cash_registers',
                event: $direction === PaymentDirection::In ? 'cash_manual_in_recorded' : 'cash_manual_out_recorded',
                description: sprintf(
                    '%s manual por S/ %s en caja %s (%s — Sustento: %s).',
                    $direction === PaymentDirection::In ? 'Ingreso' : 'Egreso',
                    $movement->amount,
                    $locked->register_code,
                    $concept,
                    $referenceDocument,
                ),
                subject: $movement,
                causer: $actor,
                properties: [
                    'register_code' => $locked->register_code,
                    'cash_register_id' => $locked->id,
                    'direction' => $direction->value,
                    'movement_type' => $movementType->value,
                    'amount' => $movement->amount,
                    'concept' => $concept,
                    'reference_document' => $referenceDocument,
                ],
                branchId: $locked->branch_id,
            );

            return $movement->load(['recordedBy']);
        });
    }

    /**
     * Closes an open cash register with physical count (arqueo) and mandatory audit when discrepancy != 0.00 (CA-08B-01).
     */
    public function closeRegister(
        User $actor,
        CashRegister $cashRegister,
        string $countedClosingAmount,
        ?string $closingNotes = null,
        ?int $explicitBranchId = null,
    ): CashRegister {
        $branchId = $explicitBranchId ?? $this->branchContext->requireBranchId();

        if ($cashRegister->branch_id !== $branchId) {
            throw new AuthorizationException(CashRegisterException::crossBranchAccess()->getMessage());
        }

        $counted = $this->calculator->roundTotal($countedClosingAmount);
        if ($this->calculator->isNegative($counted)) {
            throw ValidationException::withMessages([
                'counted_closing_amount' => 'El monto contado en el arqueo no puede ser negativo.',
            ]);
        }

        $cleanNotes = $this->nullableTrim($closingNotes);

        return DB::transaction(function () use ($actor, $cashRegister, $branchId, $counted, $cleanNotes): CashRegister {
            $locked = CashRegister::query()
                ->withoutBranchScope()
                ->whereKey($cashRegister->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->branch_id !== $branchId) {
                throw new AuthorizationException(CashRegisterException::crossBranchAccess()->getMessage());
            }

            if (! $locked->isOpen()) {
                throw ValidationException::withMessages([
                    'cash_register' => CashRegisterException::registerClosed($locked->register_code)->getMessage(),
                ]);
            }

            $summary = $this->summarizeRegister($locked);
            $expected = $summary['expected_balance'];
            $discrepancy = $this->calculator->subtract($counted, $expected, DecimalCalculator::SCALE_TOTAL);
            $hasDiscrepancy = ! $this->calculator->isZero($discrepancy);

            if ($hasDiscrepancy && ($cleanNotes === null || mb_strlen($cleanNotes) < 5)) {
                throw ValidationException::withMessages([
                    'closing_notes' => "Existe un descuadre de S/ {$discrepancy} respecto al saldo teórico (S/ {$expected}). Debes ingresar una observación justificatoria (mínimo 5 caracteres).",
                ]);
            }

            $locked->status = CashRegisterStatus::Closed;
            $locked->closed_by = $actor->id;
            $locked->closed_at = now();
            $locked->expected_closing_amount = $expected;
            $locked->counted_closing_amount = $counted;
            $locked->discrepancy_amount = $discrepancy;
            $locked->closing_notes = $cleanNotes;
            $locked->save();

            $this->auditLogger->log(
                logName: 'cash_registers',
                event: $hasDiscrepancy ? 'cash_register_closed_with_discrepancy' : 'cash_register_closed',
                description: $hasDiscrepancy
                    ? "Caja {$locked->register_code} cerrada CON DESCUADRE de S/ {$discrepancy} (Esperado: S/ {$expected}, Contado: S/ {$counted})."
                    : "Caja {$locked->register_code} cerrada cuadrada por S/ {$counted}.",
                subject: $locked,
                causer: $actor,
                properties: [
                    'register_code' => $locked->register_code,
                    'opening_amount' => $locked->opening_amount,
                    'total_in' => $summary['total_in'],
                    'total_out' => $summary['total_out'],
                    'expected_closing_amount' => $expected,
                    'counted_closing_amount' => $counted,
                    'discrepancy_amount' => $discrepancy,
                    'has_discrepancy' => $hasDiscrepancy,
                    'closing_notes' => $cleanNotes,
                ],
                branchId: $locked->branch_id,
            );

            return $locked->refresh()->load(['branch', 'openedBy', 'closedBy']);
        });
    }

    /**
     * Computes exact brick/math totals for a cash register from its immutable ledger.
     *
     * @return array{
     *     opening_amount: string,
     *     total_in: string,
     *     total_out: string,
     *     customer_cash_in: string,
     *     manual_in: string,
     *     manual_out: string,
     *     supplier_and_refund_out: string,
     *     expected_balance: string,
     *     movements_count: int
     * }
     */
    public function summarizeRegister(CashRegister $register): array
    {
        $movements = CashMovement::query()
            ->withoutBranchScope()
            ->where('cash_register_id', $register->id)
            ->get(['direction', 'movement_type', 'amount']);

        $inAmounts = [];
        $outAmounts = [];
        $customerCashIn = [];
        $manualIn = [];
        $manualOut = [];
        $otherOut = [];

        foreach ($movements as $movement) {
            $amt = $this->calculator->roundTotal($movement->amount);
            if ($movement->direction === PaymentDirection::In) {
                $inAmounts[] = $amt;
                if ($movement->movement_type === CashMovementType::CustomerCashIn) {
                    $customerCashIn[] = $amt;
                } elseif ($movement->movement_type === CashMovementType::ManualIn) {
                    $manualIn[] = $amt;
                }
            } else {
                $outAmounts[] = $amt;
                if ($movement->movement_type === CashMovementType::ManualOut) {
                    $manualOut[] = $amt;
                } else {
                    $otherOut[] = $amt;
                }
            }
        }

        $opening = $this->calculator->roundTotal($register->opening_amount);
        $totalIn = $this->calculator->sum($inAmounts, DecimalCalculator::SCALE_TOTAL);
        $totalOut = $this->calculator->sum($outAmounts, DecimalCalculator::SCALE_TOTAL);
        $expected = $this->calculator->subtract(
            $this->calculator->add($opening, $totalIn, DecimalCalculator::SCALE_TOTAL),
            $totalOut,
            DecimalCalculator::SCALE_TOTAL,
        );

        return [
            'opening_amount' => $opening,
            'total_in' => $totalIn,
            'total_out' => $totalOut,
            'customer_cash_in' => $this->calculator->sum($customerCashIn, DecimalCalculator::SCALE_TOTAL),
            'manual_in' => $this->calculator->sum($manualIn, DecimalCalculator::SCALE_TOTAL),
            'manual_out' => $this->calculator->sum($manualOut, DecimalCalculator::SCALE_TOTAL),
            'supplier_and_refund_out' => $this->calculator->sum($otherOut, DecimalCalculator::SCALE_TOTAL),
            'expected_balance' => $expected,
            'movements_count' => $movements->count(),
        ];
    }

    public function generateRegisterCode(int $branchId): string
    {
        return sprintf('CAJ%02d-%s', $branchId, strtoupper(substr(Str::ulid()->toBase32(), -10)));
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
