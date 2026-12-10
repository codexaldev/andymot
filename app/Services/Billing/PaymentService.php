<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\CurrencyCode;
use App\Enums\DocumentSeriesType;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentDirection;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTargetType;
use App\Exceptions\PaymentException;
use App\Models\Bank;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Purchase;
use App\Models\ServiceOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\YapeAccount;
use App\Services\Audit\OperationalAuditService;
use App\Services\AuditLogger;
use App\Services\Cash\CashRegisterService;
use App\Services\Workshop\MechanicCommissionService;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Transactional, branch-isolated payment & allocation engine (R-BR-01 / CA-08A-01 / CA-08A-02).
 *
 * Guarantees:
 * - Zero mutations to `invoices` when recording, allocating, or voiding payments.
 * - Strict branch isolation rejecting any cross-branch order, invoice, or purchase allocation with 403.
 * - Deterministic row locking (SELECT ... FOR UPDATE) preventing concurrent over-allocation or over-payment.
 */
final readonly class PaymentService
{
    public function __construct(
        private BranchContext $branchContext,
        private InvoiceBalanceService $balanceService,
        private CashRegisterService $cashRegisterService,
        private MechanicCommissionService $mechanicCommissionService,
        private DecimalCalculator $calculator,
        private AuditLogger $auditLogger,
        private OperationalAuditService $operationalAuditService,
    ) {}

    /**
     * Records a customer payment (either as an advance on an active service order or allocated to 1..N same-branch invoices).
     *
     * @param  array<string, mixed>  $data
     */
    public function recordCustomerPayment(User $actor, array $data, ?int $explicitBranchId = null): Payment
    {
        $serviceOrderId = isset($data['service_order_id']) && is_numeric($data['service_order_id']) && (int) $data['service_order_id'] > 0
            ? (int) $data['service_order_id']
            : null;

        $allocationsInput = $this->normalizeAllocationRows($data['allocations'] ?? [], 'invoice_id');

        $branchId = $explicitBranchId;
        if ($branchId === null && $this->branchContext->isGlobal()) {
            if ($serviceOrderId !== null) {
                $branchId = ServiceOrder::query()->withoutBranchScope()->whereKey($serviceOrderId)->value('branch_id');
            } elseif ($allocationsInput !== []) {
                $branchId = Invoice::query()->withoutBranchScope()->whereKey($allocationsInput[0]['target_id'])->value('branch_id');
            }
        }
        $branchId = is_numeric($branchId) ? (int) $branchId : $this->branchContext->requireBranchId();
        $methodData = $this->resolvePaymentMethodAndAmounts($data);
        $paidAt = isset($data['paid_at']) && is_string($data['paid_at']) && trim($data['paid_at']) !== ''
            ? CarbonImmutable::parse($data['paid_at'])
            : now();

        if ($serviceOrderId === null && $allocationsInput === []) {
            throw ValidationException::withMessages([
                'allocations' => 'Debes seleccionar una orden de servicio (adelanto) o al menos un comprobante para imputar el pago.',
            ]);
        }

        if ($serviceOrderId !== null && $allocationsInput !== []) {
            throw ValidationException::withMessages([
                'service_order_id' => 'Un pago no puede registrarse simultáneamente como adelanto de orden y como imputación directa a comprobantes.',
            ]);
        }

        return DB::transaction(function () use (
            $actor,
            $branchId,
            $data,
            $methodData,
            $paidAt,
            $serviceOrderId,
            $allocationsInput,
        ): Payment {
            $clientId = isset($data['client_id']) && is_numeric($data['client_id']) && (int) $data['client_id'] > 0
                ? (int) $data['client_id']
                : null;

            $lockedOrder = null;
            if ($serviceOrderId !== null) {
                $lockedOrder = ServiceOrder::query()
                    ->withoutBranchScope()
                    ->whereKey($serviceOrderId)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedOrder->branch_id !== $branchId) {
                    throw new AuthorizationException(PaymentException::crossBranchAllocation()->getMessage());
                }

                if ($lockedOrder->status->isTerminal()) {
                    throw ValidationException::withMessages([
                        'service_order_id' => 'No se pueden registrar adelantos en una orden en estado terminal.',
                    ]);
                }

                $hasActiveInvoice = Invoice::query()
                    ->withoutBranchScope()
                    ->where('service_order_id', $lockedOrder->id)
                    ->where('status', '!=', InvoiceStatus::Cancelled->value)
                    ->exists();

                if ($hasActiveInvoice) {
                    throw ValidationException::withMessages([
                        'service_order_id' => 'Esta orden ya fue liquidada. Imputa el cobro directamente a su comprobante emitido.',
                    ]);
                }

                $clientId = $lockedOrder->client_id;
            }

            /** @var list<array{invoice: Invoice, amount: string}> $validatedAllocations */
            $validatedAllocations = [];
            if ($allocationsInput !== []) {
                $invoiceIds = array_values(array_unique(array_map(
                    static fn (array $row): int => $row['target_id'],
                    $allocationsInput,
                )));
                sort($invoiceIds);

                $lockedInvoices = Invoice::query()
                    ->withoutBranchScope()
                    ->whereIn('id', $invoiceIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                $summaries = $this->balanceService->summarizeInvoices($lockedInvoices);
                $totalAllocated = '0.00';

                foreach ($allocationsInput as $idx => $row) {
                    $invoice = $lockedInvoices->get($row['target_id']);
                    if (! $invoice instanceof Invoice) {
                        throw ValidationException::withMessages([
                            "allocations.{$idx}.invoice_id" => 'El comprobante seleccionado no existe.',
                        ]);
                    }

                    if ($invoice->branch_id !== $branchId) {
                        throw new AuthorizationException(PaymentException::crossBranchAllocation()->getMessage());
                    }

                    if ($invoice->status !== InvoiceStatus::Issued || $invoice->document_type === DocumentSeriesType::Quote) {
                        throw ValidationException::withMessages([
                            "allocations.{$idx}.invoice_id" => "El documento {$invoice->full_number} no admite imputación de pagos.",
                        ]);
                    }

                    if ($clientId === null) {
                        $clientId = $invoice->client_id;
                    }

                    $balanceDue = $summaries[$invoice->id]['balance_due'];
                    if ($this->calculator->isGreaterThan($row['amount'], $balanceDue)) {
                        throw ValidationException::withMessages([
                            "allocations.{$idx}.amount" => "El monto imputado ({$row['amount']}) excede el saldo pendiente ({$balanceDue}) de {$invoice->full_number}.",
                        ]);
                    }

                    $totalAllocated = $this->calculator->add($totalAllocated, $row['amount'], DecimalCalculator::SCALE_TOTAL);
                    $validatedAllocations[] = [
                        'invoice' => $invoice,
                        'amount' => $row['amount'],
                    ];
                }

                if ($this->calculator->isGreaterThan($totalAllocated, $methodData['amount_pen'])) {
                    throw ValidationException::withMessages([
                        'allocations' => "La suma de imputaciones ({$totalAllocated}) supera el importe del pago en soles ({$methodData['amount_pen']}).",
                    ]);
                }
            }

            $allowGenericClient = $clientId === null
                && collect($validatedAllocations)->every(static fn (array $entry): bool => $entry['invoice']->client_id === null);

            if (! $allowGenericClient && ($clientId === null || ! Client::query()->whereKey($clientId)->exists())) {
                throw ValidationException::withMessages([
                    'client_id' => 'Debes indicar un cliente válido para el pago.',
                ]);
            }

            $payment = Payment::query()->create([
                'branch_id' => $branchId,
                'payment_code' => $this->generatePaymentCode($branchId),
                'direction' => PaymentDirection::In,
                'target_type' => PaymentTargetType::CustomerReceipt,
                'client_id' => $clientId,
                'supplier_id' => null,
                'service_order_id' => $lockedOrder?->id,
                'payment_method' => $methodData['payment_method'],
                'bank_id' => $methodData['bank_id'],
                'yape_account_id' => $methodData['yape_account_id'],
                'currency_code' => $methodData['currency_code'],
                'exchange_rate' => $methodData['exchange_rate'],
                'amount' => $methodData['amount'],
                'amount_pen' => $methodData['amount_pen'],
                'reference_number' => $methodData['reference_number'],
                'paid_at' => $paidAt,
                'status' => PaymentStatus::Active,
                'recorded_by' => $actor->id,
                'notes' => $this->nullableTrim($data['notes'] ?? null),
            ]);

            $this->cashRegisterService->recordPaymentCashMovement($actor, $payment);

            foreach ($validatedAllocations as $entry) {
                PaymentAllocation::query()->create([
                    'branch_id' => $branchId,
                    'payment_id' => $payment->id,
                    'invoice_id' => $entry['invoice']->id,
                    'purchase_id' => null,
                    'amount' => $entry['amount'],
                    'allocated_by' => $actor->id,
                    'allocated_at' => $paidAt,
                    'notes' => $this->nullableTrim($data['notes'] ?? null),
                ]);
            }

            if ($validatedAllocations !== []) {
                $this->mechanicCommissionService->syncForPaymentInvoices($payment->id, $actor);

                foreach ($validatedAllocations as $entry) {
                    $this->operationalAuditService->record(
                        actor: $actor,
                        action: 'invoice_collected',
                        documentNumber: $entry['invoice']->full_number,
                        description: "Cobró Boleta #{$entry['invoice']->full_number}",
                        branchId: $branchId,
                        occurredAt: $paidAt,
                    );
                }
            }

            $this->auditLogger->log(
                logName: 'payments',
                event: $lockedOrder instanceof ServiceOrder ? 'service_order_advance_recorded' : 'customer_payment_recorded',
                description: $lockedOrder instanceof ServiceOrder
                    ? "Adelanto {$payment->payment_code} por S/ {$payment->amount_pen} registrado en orden {$lockedOrder->order_code}."
                    : "Cobro {$payment->payment_code} por S/ {$payment->amount_pen} registrado e imputado.",
                subject: $payment,
                causer: $actor,
                properties: [
                    'payment_code' => $payment->payment_code,
                    'payment_method' => $payment->payment_method->value,
                    'amount_pen' => $payment->amount_pen,
                    'service_order_id' => $lockedOrder?->id,
                    'allocations_count' => count($validatedAllocations),
                ],
                branchId: $branchId,
            );

            return $payment->load(['client', 'bank', 'yapeAccount', 'serviceOrder', 'allocations.invoice']);
        });
    }

    /**
     * Records an AP payment to a supplier allocated to 1..N same-branch purchases.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordSupplierPayment(User $actor, array $data, ?int $explicitBranchId = null): Payment
    {
        $allocationsInput = $this->normalizeAllocationRows($data['allocations'] ?? [], 'purchase_id');
        if ($allocationsInput === []) {
            throw ValidationException::withMessages([
                'allocations' => 'Debes seleccionar al menos una compra de proveedor para imputar el pago.',
            ]);
        }

        $branchId = $explicitBranchId;
        if ($branchId === null && $this->branchContext->isGlobal()) {
            $branchId = Purchase::query()->withoutBranchScope()->whereKey($allocationsInput[0]['target_id'])->value('branch_id');
        }
        $branchId = is_numeric($branchId) ? (int) $branchId : $this->branchContext->requireBranchId();
        $methodData = $this->resolvePaymentMethodAndAmounts($data);
        $paidAt = isset($data['paid_at']) && is_string($data['paid_at']) && trim($data['paid_at']) !== ''
            ? CarbonImmutable::parse($data['paid_at'])
            : now();

        return DB::transaction(function () use ($actor, $branchId, $data, $methodData, $paidAt, $allocationsInput): Payment {
            $supplierId = isset($data['supplier_id']) && is_numeric($data['supplier_id']) && (int) $data['supplier_id'] > 0
                ? (int) $data['supplier_id']
                : null;

            $purchaseIds = array_values(array_unique(array_map(
                static fn (array $row): int => $row['target_id'],
                $allocationsInput,
            )));
            sort($purchaseIds);

            $lockedPurchases = Purchase::query()
                ->withoutBranchScope()
                ->whereIn('id', $purchaseIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $summaries = $this->balanceService->summarizePurchases($lockedPurchases);
            $totalAllocated = '0.00';
            /** @var list<array{purchase: Purchase, amount: string}> $validatedAllocations */
            $validatedAllocations = [];

            foreach ($allocationsInput as $idx => $row) {
                $purchase = $lockedPurchases->get($row['target_id']);
                if (! $purchase instanceof Purchase) {
                    throw ValidationException::withMessages([
                        "allocations.{$idx}.purchase_id" => 'La compra seleccionada no existe.',
                    ]);
                }

                if ($purchase->branch_id !== $branchId) {
                    throw new AuthorizationException(PaymentException::crossBranchAllocation()->getMessage());
                }

                if ($supplierId === null) {
                    $supplierId = $purchase->supplier_id;
                } elseif ($purchase->supplier_id !== $supplierId) {
                    throw ValidationException::withMessages([
                        "allocations.{$idx}.purchase_id" => 'Todas las compras imputadas en un mismo abono deben pertenecer al mismo proveedor.',
                    ]);
                }

                $balanceDue = $summaries[$purchase->id]['balance_due_pen'];
                if ($this->calculator->isGreaterThan($row['amount'], $balanceDue)) {
                    throw ValidationException::withMessages([
                        "allocations.{$idx}.amount" => "El abono ({$row['amount']}) excede el saldo pendiente ({$balanceDue}) de la compra {$purchase->fullDocumentNumber()}.",
                    ]);
                }

                $totalAllocated = $this->calculator->add($totalAllocated, $row['amount'], DecimalCalculator::SCALE_TOTAL);
                $validatedAllocations[] = [
                    'purchase' => $purchase,
                    'amount' => $row['amount'],
                ];
            }

            if ($this->calculator->isGreaterThan($totalAllocated, $methodData['amount_pen'])) {
                throw ValidationException::withMessages([
                    'allocations' => "La suma de abonos ({$totalAllocated}) supera el monto del pago ({$methodData['amount_pen']}).",
                ]);
            }

            if (! Supplier::query()->whereKey($supplierId)->exists()) {
                throw ValidationException::withMessages([
                    'supplier_id' => 'Debes indicar un proveedor válido.',
                ]);
            }

            $payment = Payment::query()->create([
                'branch_id' => $branchId,
                'payment_code' => $this->generatePaymentCode($branchId),
                'direction' => PaymentDirection::Out,
                'target_type' => PaymentTargetType::SupplierPayment,
                'client_id' => null,
                'supplier_id' => $supplierId,
                'service_order_id' => null,
                'payment_method' => $methodData['payment_method'],
                'bank_id' => $methodData['bank_id'],
                'yape_account_id' => $methodData['yape_account_id'],
                'currency_code' => $methodData['currency_code'],
                'exchange_rate' => $methodData['exchange_rate'],
                'amount' => $methodData['amount'],
                'amount_pen' => $methodData['amount_pen'],
                'reference_number' => $methodData['reference_number'],
                'paid_at' => $paidAt,
                'status' => PaymentStatus::Active,
                'recorded_by' => $actor->id,
                'notes' => $this->nullableTrim($data['notes'] ?? null),
            ]);

            $this->cashRegisterService->recordPaymentCashMovement($actor, $payment);

            foreach ($validatedAllocations as $entry) {
                PaymentAllocation::query()->create([
                    'branch_id' => $branchId,
                    'payment_id' => $payment->id,
                    'invoice_id' => null,
                    'purchase_id' => $entry['purchase']->id,
                    'amount' => $entry['amount'],
                    'allocated_by' => $actor->id,
                    'allocated_at' => $paidAt,
                    'notes' => $this->nullableTrim($data['notes'] ?? null),
                ]);
            }

            $this->auditLogger->log(
                logName: 'payments',
                event: 'supplier_payment_recorded',
                description: "Abono a proveedor {$payment->payment_code} por S/ {$payment->amount_pen} registrado.",
                subject: $payment,
                causer: $actor,
                properties: [
                    'payment_code' => $payment->payment_code,
                    'supplier_id' => $supplierId,
                    'payment_method' => $payment->payment_method->value,
                    'amount_pen' => $payment->amount_pen,
                    'allocations_count' => count($validatedAllocations),
                ],
                branchId: $branchId,
            );

            return $payment->load(['supplier', 'bank', 'yapeAccount', 'allocations.purchase']);
        });
    }

    /**
     * Allocates unallocated balance from an existing active customer payment to 1..N same-branch invoices (CA-08A-01).
     *
     * @param  list<array<string, mixed>>  $rawAllocations
     */
    public function allocateCustomerPayment(User $actor, Payment $payment, array $rawAllocations, ?string $notes = null): Payment
    {
        $allocationsInput = $this->normalizeAllocationRows($rawAllocations, 'invoice_id');
        if ($allocationsInput === []) {
            throw ValidationException::withMessages([
                'allocations' => 'Debes indicar al menos un comprobante y monto a imputar.',
            ]);
        }

        return DB::transaction(function () use ($actor, $payment, $allocationsInput, $notes): Payment {
            $lockedPayment = Payment::query()
                ->withoutBranchScope()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPayment->status !== PaymentStatus::Active) {
                throw ValidationException::withMessages([
                    'payment' => PaymentException::alreadyVoided($lockedPayment->payment_code)->getMessage(),
                ]);
            }

            if ($lockedPayment->direction !== PaymentDirection::In) {
                throw ValidationException::withMessages([
                    'payment' => 'Solo los pagos recibidos de clientes pueden imputarse a comprobantes de venta.',
                ]);
            }

            $paymentSummary = $this->balanceService->summarizePayments([$lockedPayment])[$lockedPayment->id];
            $availableToAllocate = $paymentSummary['unallocated_amount'];

            $invoiceIds = array_values(array_unique(array_map(
                static fn (array $row): int => $row['target_id'],
                $allocationsInput,
            )));
            sort($invoiceIds);

            $lockedInvoices = Invoice::query()
                ->withoutBranchScope()
                ->whereIn('id', $invoiceIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $invoiceSummaries = $this->balanceService->summarizeInvoices($lockedInvoices);
            $requestedSum = '0.00';

            foreach ($allocationsInput as $idx => $row) {
                $invoice = $lockedInvoices->get($row['target_id']);
                if (! $invoice instanceof Invoice) {
                    throw ValidationException::withMessages([
                        "allocations.{$idx}.invoice_id" => 'El comprobante seleccionado no existe.',
                    ]);
                }

                if ($invoice->branch_id !== $lockedPayment->branch_id) {
                    throw new AuthorizationException(PaymentException::crossBranchAllocation()->getMessage());
                }

                if ($invoice->status !== InvoiceStatus::Issued || $invoice->document_type === DocumentSeriesType::Quote) {
                    throw ValidationException::withMessages([
                        "allocations.{$idx}.invoice_id" => "El documento {$invoice->full_number} no admite imputación de pagos.",
                    ]);
                }

                $balanceDue = $invoiceSummaries[$invoice->id]['balance_due'];
                if ($this->calculator->isGreaterThan($row['amount'], $balanceDue)) {
                    throw ValidationException::withMessages([
                        "allocations.{$idx}.amount" => "El monto ({$row['amount']}) excede el saldo pendiente ({$balanceDue}) de {$invoice->full_number}.",
                    ]);
                }

                $requestedSum = $this->calculator->add($requestedSum, $row['amount'], DecimalCalculator::SCALE_TOTAL);
            }

            if ($this->calculator->isGreaterThan($requestedSum, $availableToAllocate)) {
                throw ValidationException::withMessages([
                    'allocations' => "El monto total a imputar ({$requestedSum}) supera el saldo libre del pago ({$availableToAllocate}).",
                ]);
            }

            $now = now();
            foreach ($allocationsInput as $row) {
                PaymentAllocation::query()->create([
                    'branch_id' => $lockedPayment->branch_id,
                    'payment_id' => $lockedPayment->id,
                    'invoice_id' => $row['target_id'],
                    'purchase_id' => null,
                    'amount' => $row['amount'],
                    'allocated_by' => $actor->id,
                    'allocated_at' => $now,
                    'notes' => $this->nullableTrim($notes),
                ]);
            }

            $this->mechanicCommissionService->syncForPaymentInvoices($lockedPayment->id, $actor);

            $this->auditLogger->log(
                logName: 'payments',
                event: 'payment_allocated',
                description: "Pago {$lockedPayment->payment_code} imputado por S/ {$requestedSum} a ".count($allocationsInput).' comprobante(s).',
                subject: $lockedPayment,
                causer: $actor,
                properties: [
                    'payment_code' => $lockedPayment->payment_code,
                    'allocated_total' => $requestedSum,
                    'invoice_ids' => $invoiceIds,
                ],
                branchId: $lockedPayment->branch_id,
            );

            return $lockedPayment->load(['allocations.invoice']);
        });
    }

    /**
     * Auto-allocates active unallocated service-order advances to the newly issued invoice inside settlement (CA-08A-01).
     * Must be invoked inside an open DB transaction without mutating the invoice row (CA-08A-02).
     *
     * @return list<PaymentAllocation>
     */
    public function autoAllocateOrderAdvances(User $actor, ServiceOrder $lockedOrder, Invoice $invoice): array
    {
        if (! $this->calculator->isPositive($invoice->total)) {
            return [];
        }

        $advances = Payment::query()
            ->withoutBranchScope()
            ->where('branch_id', $lockedOrder->branch_id)
            ->where('service_order_id', $lockedOrder->id)
            ->where('status', PaymentStatus::Active->value)
            ->where('direction', PaymentDirection::In->value)
            ->orderBy('paid_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($advances->isEmpty()) {
            return [];
        }

        $paymentSummaries = $this->balanceService->summarizePayments($advances);
        $remainingInvoiceBalance = $this->calculator->roundTotal($invoice->total);
        $createdAllocations = [];
        $now = now();

        foreach ($advances as $advance) {
            if (! $this->calculator->isPositive($remainingInvoiceBalance)) {
                break;
            }

            $available = $paymentSummaries[$advance->id]['unallocated_amount'];
            if (! $this->calculator->isPositive($available)) {
                continue;
            }

            $toAllocate = $this->calculator->isGreaterThan($available, $remainingInvoiceBalance)
                ? $remainingInvoiceBalance
                : $available;

            $allocation = PaymentAllocation::query()->create([
                'branch_id' => $lockedOrder->branch_id,
                'payment_id' => $advance->id,
                'invoice_id' => $invoice->id,
                'purchase_id' => null,
                'amount' => $toAllocate,
                'allocated_by' => $actor->id,
                'allocated_at' => $now,
                'notes' => "Imputación automática de adelanto de orden {$lockedOrder->order_code}.",
            ]);

            $createdAllocations[] = $allocation;
            $remainingInvoiceBalance = $this->calculator->subtract(
                $remainingInvoiceBalance,
                $toAllocate,
                DecimalCalculator::SCALE_TOTAL,
            );
        }

        return $createdAllocations;
    }

    /**
     * Records a refund outbound payment tied to a customer internal return (called inside InternalReturnService transaction).
     *
     * @param  array<string, mixed>  $methodInput
     */
    public function recordCustomerRefund(
        User $actor,
        int $branchId,
        int $clientId,
        string $refundAmountPen,
        array $methodInput,
        string $notes,
    ): Payment {
        $methodData = $this->resolvePaymentMethodAndAmounts([
            ...$methodInput,
            'currency_code' => CurrencyCode::Pen->value,
            'exchange_rate' => '1.0000',
            'amount' => $refundAmountPen,
        ]);

        $payment = Payment::query()->create([
            'branch_id' => $branchId,
            'payment_code' => $this->generatePaymentCode($branchId),
            'direction' => PaymentDirection::Out,
            'target_type' => PaymentTargetType::CustomerRefund,
            'client_id' => $clientId,
            'supplier_id' => null,
            'service_order_id' => null,
            'payment_method' => $methodData['payment_method'],
            'bank_id' => $methodData['bank_id'],
            'yape_account_id' => $methodData['yape_account_id'],
            'currency_code' => CurrencyCode::Pen,
            'exchange_rate' => '1.0000',
            'amount' => $refundAmountPen,
            'amount_pen' => $refundAmountPen,
            'reference_number' => $methodData['reference_number'],
            'paid_at' => now(),
            'status' => PaymentStatus::Active,
            'recorded_by' => $actor->id,
            'notes' => $notes,
        ]);

        $this->cashRegisterService->recordPaymentCashMovement($actor, $payment);

        return $payment;
    }

    /**
     * Voids an active immutable payment with mandatory reason and full audit log (never mutates invoices).
     */
    public function voidPayment(User $actor, Payment $payment, string $reason): Payment
    {
        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 5) {
            throw ValidationException::withMessages([
                'void_reason' => 'Debes indicar un motivo detallado para anular el pago (mínimo 5 caracteres).',
            ]);
        }

        return DB::transaction(function () use ($actor, $payment, $cleanReason): Payment {
            $locked = Payment::query()
                ->withoutBranchScope()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === PaymentStatus::Voided) {
                throw ValidationException::withMessages([
                    'payment' => PaymentException::alreadyVoided($locked->payment_code)->getMessage(),
                ]);
            }

            if ($locked->target_type === PaymentTargetType::CustomerRefund) {
                throw ValidationException::withMessages([
                    'payment' => 'Los egresos de reembolso vinculados a una devolución interna no pueden anularse directamente.',
                ]);
            }

            $this->cashRegisterService->recordPaymentVoidReversal($actor, $locked, $cleanReason);

            $locked->status = PaymentStatus::Voided;
            $locked->voided_by = $actor->id;
            $locked->voided_at = now();
            $locked->void_reason = $cleanReason;
            $locked->save();

            $this->mechanicCommissionService->syncForPaymentInvoices(
                $locked->id,
                $actor,
                "Reversa por anulación de pago {$locked->payment_code}: {$cleanReason}",
            );

            $this->auditLogger->log(
                logName: 'payments',
                event: 'payment_voided',
                description: "Pago {$locked->payment_code} por S/ {$locked->amount_pen} anulado. Motivo: {$cleanReason}",
                subject: $locked,
                causer: $actor,
                properties: [
                    'payment_code' => $locked->payment_code,
                    'amount_pen' => $locked->amount_pen,
                    'void_reason' => $cleanReason,
                ],
                branchId: $locked->branch_id,
            );

            return $locked->refresh();
        });
    }

    public function generatePaymentCode(int $branchId): string
    {
        return sprintf('PAG%02d-%s', $branchId, strtoupper(substr(Str::ulid()->toBase32(), -10)));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     payment_method: PaymentMethod,
     *     bank_id: ?int,
     *     yape_account_id: ?int,
     *     currency_code: CurrencyCode,
     *     exchange_rate: string,
     *     amount: string,
     *     amount_pen: string,
     *     reference_number: ?string
     * }
     */
    private function resolvePaymentMethodAndAmounts(array $data): array
    {
        $method = PaymentMethod::from((string) ($data['payment_method'] ?? PaymentMethod::Cash->value));
        $currency = CurrencyCode::from((string) ($data['currency_code'] ?? CurrencyCode::Pen->value));
        $exchangeRate = $currency === CurrencyCode::Pen
            ? '1.0000'
            : $this->calculator->roundUnit((string) ($data['exchange_rate'] ?? '0'));

        if (! $this->calculator->isPositive($exchangeRate)) {
            throw ValidationException::withMessages([
                'exchange_rate' => 'El tipo de cambio debe ser mayor a cero para pagos en USD.',
            ]);
        }

        $amount = $this->calculator->roundTotal((string) ($data['amount'] ?? '0'));
        if (! $this->calculator->isPositive($amount)) {
            throw ValidationException::withMessages([
                'amount' => 'El monto del pago debe ser mayor a cero.',
            ]);
        }

        $amountPen = $currency === CurrencyCode::Pen
            ? $amount
            : $this->calculator->multiply($amount, $exchangeRate, DecimalCalculator::SCALE_TOTAL);

        $bankId = isset($data['bank_id']) && is_numeric($data['bank_id']) && (int) $data['bank_id'] > 0
            ? (int) $data['bank_id']
            : null;
        $yapeAccountId = isset($data['yape_account_id']) && is_numeric($data['yape_account_id']) && (int) $data['yape_account_id'] > 0
            ? (int) $data['yape_account_id']
            : null;

        if ($method->requiresBank()) {
            if ($bankId === null || ! Bank::query()->where('is_active', true)->whereKey($bankId)->exists()) {
                throw ValidationException::withMessages([
                    'bank_id' => 'Debes seleccionar una cuenta bancaria activa para transferencias.',
                ]);
            }
            $yapeAccountId = null;
        } elseif ($method->requiresWalletAccount()) {
            if ($yapeAccountId === null || ! YapeAccount::query()->where('is_active', true)->whereKey($yapeAccountId)->exists()) {
                throw ValidationException::withMessages([
                    'yape_account_id' => 'Debes seleccionar una cuenta Yape / Plin activa.',
                ]);
            }
            $bankId = null;
        } else {
            $bankId = null;
            $yapeAccountId = null;
        }

        return [
            'payment_method' => $method,
            'bank_id' => $bankId,
            'yape_account_id' => $yapeAccountId,
            'currency_code' => $currency,
            'exchange_rate' => $exchangeRate,
            'amount' => $amount,
            'amount_pen' => $amountPen,
            'reference_number' => $this->nullableTrim($data['reference_number'] ?? null),
        ];
    }

    /**
     * @return list<array{target_id: int, amount: string}>
     */
    private function normalizeAllocationRows(mixed $rawRows, string $idKey): array
    {
        if (! is_array($rawRows)) {
            return [];
        }

        $normalized = [];
        foreach (array_values($rawRows) as $idx => $row) {
            if (! is_array($row)) {
                continue;
            }

            $targetId = isset($row[$idKey]) && is_numeric($row[$idKey]) ? (int) $row[$idKey] : 0;
            $amount = $this->calculator->roundTotal((string) ($row['amount'] ?? '0'));

            if ($targetId <= 0) {
                throw ValidationException::withMessages([
                    "allocations.{$idx}.{$idKey}" => 'Debes seleccionar un documento válido.',
                ]);
            }

            if (! $this->calculator->isPositive($amount)) {
                throw ValidationException::withMessages([
                    "allocations.{$idx}.amount" => 'El monto imputado debe ser mayor a cero.',
                ]);
            }

            $normalized[] = [
                'target_id' => $targetId,
                'amount' => $amount,
            ];
        }

        return $normalized;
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
