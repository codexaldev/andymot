<?php

declare(strict_types=1);

namespace App\Services\Workshop;

use App\Enums\CommissionAccrualMode;
use App\Enums\CommissionEntryType;
use App\Enums\CommissionType;
use App\Enums\DocumentSeriesType;
use App\Enums\InvoiceOrigin;
use App\Enums\InvoiceStatus;
use App\Enums\ServiceOrderItemType;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\MechanicCommission;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Billing\InvoiceBalanceService;
use App\Services\CompanySettingsService;
use App\Support\Math\DecimalCalculator;
use Illuminate\Support\Facades\DB;

/**
 * Immutable branch-isolated mechanic commission ledger on labor items (R-BR-01 / CA-10-03).
 *
 * - Accrues at 100% collection (default `on_full_payment`) or proportionally (`proportional`).
 * - Inserts immutable negative compensating `reversal` entries on invoice cancellation,
 *   SUNAT Credit Note / Void, or payment voiding.
 */
final readonly class MechanicCommissionService
{
    public function __construct(
        private CompanySettingsService $companySettingsService,
        private InvoiceBalanceService $balanceService,
        private DecimalCalculator $calculator,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * Synchronizes commissions for a single invoice inside an open transaction.
     */
    public function syncForInvoice(Invoice $invoice, User $actor, ?string $reversalReason = null): void
    {
        if (
            $invoice->origin !== InvoiceOrigin::Workshop
            || $invoice->service_order_id === null
            || $invoice->document_type === DocumentSeriesType::Quote
            || $invoice->document_type->isNote()
        ) {
            return;
        }

        $company = $this->companySettingsService->getSetting();
        $mode = $company->commission_accrual_mode;

        $lockedInvoice = Invoice::query()
            ->withoutBranchScope()
            ->with([
                'items' => static function ($q): void {
                    $q->withoutBranchScope()->orderBy('id');
                },
            ])
            ->whereKey($invoice->id)
            ->lockForUpdate()
            ->first();

        if (! $lockedInvoice instanceof Invoice) {
            return;
        }

        $targetRatio = $this->resolveTargetRatio($lockedInvoice, $mode);

        $laborItems = $lockedInvoice->items->filter(
            static fn (InvoiceItem $item): bool => $item->item_type === ServiceOrderItemType::Labor
                && $item->employee_id !== null
                && ! $item->is_warranty_covered,
        );

        if ($laborItems->isEmpty()) {
            return;
        }

        $existingByItem = MechanicCommission::query()
            ->withoutBranchScope()
            ->where('branch_id', $lockedInvoice->branch_id)
            ->where('invoice_id', $lockedInvoice->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->groupBy('invoice_item_id');

        $now = now();

        foreach ($laborItems as $item) {
            $employee = Employee::query()
                ->withoutBranchScope()
                ->find($item->employee_id);

            if (! $employee instanceof Employee || $employee->commission_type === CommissionType::None) {
                continue;
            }

            $baseCommission = $this->calculateFullLineCommission($item, $employee);
            if (! $this->calculator->isPositive($baseCommission)) {
                continue;
            }

            $targetAmount = $this->calculator->compare($targetRatio, '1.0000') === 0
                ? $baseCommission
                : ($this->calculator->isZero($targetRatio)
                    ? '0.00'
                    : $this->calculator->multiply($baseCommission, $targetRatio, DecimalCalculator::SCALE_TOTAL));

            $itemEntries = $existingByItem->get($item->id, collect());
            $currentNet = $this->calculator->sum(
                $itemEntries->pluck('commission_amount')->map(static fn ($v): string => (string) $v)->all(),
                DecimalCalculator::SCALE_TOTAL,
            );

            $delta = $this->calculator->subtract($targetAmount, $currentNet, DecimalCalculator::SCALE_TOTAL);
            if ($this->calculator->isZero($delta)) {
                continue;
            }

            if ($this->calculator->isPositive($delta)) {
                MechanicCommission::query()->create([
                    'branch_id' => $lockedInvoice->branch_id,
                    'employee_id' => $employee->id,
                    'service_order_id' => (int) $lockedInvoice->service_order_id,
                    'invoice_id' => $lockedInvoice->id,
                    'invoice_item_id' => $item->id,
                    'entry_type' => CommissionEntryType::Accrual,
                    'reversed_commission_id' => null,
                    'commission_type' => $employee->commission_type,
                    'commission_rate_or_value' => $employee->commission_value,
                    'labor_base_amount' => $this->calculator->roundTotal($item->line_total),
                    'collected_ratio' => $targetRatio,
                    'commission_amount' => $delta,
                    'occurred_at' => $now,
                    'created_by' => $actor->id,
                    'notes' => "Comisión devengada sobre {$lockedInvoice->full_number} ({$item->description}).",
                ]);
            } else {
                $lastAccrual = $itemEntries
                    ->filter(static fn (MechanicCommission $entry): bool => $entry->entry_type === CommissionEntryType::Accrual)
                    ->last();

                MechanicCommission::query()->create([
                    'branch_id' => $lockedInvoice->branch_id,
                    'employee_id' => $employee->id,
                    'service_order_id' => (int) $lockedInvoice->service_order_id,
                    'invoice_id' => $lockedInvoice->id,
                    'invoice_item_id' => $item->id,
                    'entry_type' => CommissionEntryType::Reversal,
                    'reversed_commission_id' => $lastAccrual instanceof MechanicCommission ? $lastAccrual->id : null,
                    'commission_type' => $employee->commission_type,
                    'commission_rate_or_value' => $employee->commission_value,
                    'labor_base_amount' => $this->calculator->roundTotal($item->line_total),
                    'collected_ratio' => $targetRatio,
                    'commission_amount' => $delta, // Strictly negative (< 0)
                    'occurred_at' => $now,
                    'created_by' => $actor->id,
                    'notes' => $reversalReason ?? "Reversa compensatoria de comisión sobre {$lockedInvoice->full_number}.",
                ]);

                $this->auditLogger->log(
                    logName: 'commissions',
                    event: 'mechanic_commission_reversed',
                    description: "Asiento compensatorio ({$delta}) registrado para {$employee->full_name} en {$lockedInvoice->full_number}.",
                    subject: $lockedInvoice,
                    causer: $actor,
                    properties: [
                        'employee_id' => $employee->id,
                        'invoice_id' => $lockedInvoice->id,
                        'full_number' => $lockedInvoice->full_number,
                        'reversal_amount' => $delta,
                        'reason' => $reversalReason,
                    ],
                    branchId: $lockedInvoice->branch_id,
                );
            }
        }
    }

    /**
     * Re-evaluates commissions for all workshop invoices linked to a customer payment.
     */
    public function syncForPaymentInvoices(int $paymentId, User $actor, ?string $reversalReason = null): void
    {
        $invoiceIds = DB::table('payment_allocations')
            ->where('payment_id', $paymentId)
            ->whereNotNull('invoice_id')
            ->distinct()
            ->pluck('invoice_id')
            ->all();

        foreach ($invoiceIds as $invoiceId) {
            $invoice = Invoice::query()->withoutBranchScope()->find((int) $invoiceId);
            if ($invoice instanceof Invoice) {
                $this->syncForInvoice($invoice, $actor, $reversalReason);
            }
        }
    }

    private function resolveTargetRatio(Invoice $invoice, CommissionAccrualMode $mode): string
    {
        if ($invoice->status === InvoiceStatus::Cancelled) {
            return '0.0000';
        }

        $summary = $this->balanceService->summarizeInvoice($invoice);
        $netTotal = $summary['net_total'];
        if (! $this->calculator->isPositive($netTotal)) {
            return '0.0000';
        }

        // Check if Credit Notes specifically reversed labor lines (partial NC case)
        $paid = $summary['paid_amount'];
        if (! $this->calculator->isPositive($paid)) {
            return '0.0000';
        }

        $rawRatio = $this->calculator->divide($paid, $invoice->total, DecimalCalculator::SCALE_UNIT);
        if ($this->calculator->isGreaterThan($rawRatio, '1.0000')) {
            $rawRatio = '1.0000';
        }

        // Factor in remaining active proportion after Credit Notes (e.g. partial NC reduces net_total)
        $netFactor = $this->calculator->divide($netTotal, $invoice->total, DecimalCalculator::SCALE_UNIT);
        if ($this->calculator->isGreaterThan($netFactor, '1.0000')) {
            $netFactor = '1.0000';
        }

        if ($mode === CommissionAccrualMode::OnFullPayment) {
            return $this->calculator->isZero($summary['balance_due']) ? $netFactor : '0.0000';
        }

        $effectiveRatio = $this->calculator->multiply($rawRatio, $netFactor, DecimalCalculator::SCALE_UNIT);

        return $this->calculator->isGreaterThan($effectiveRatio, '1.0000') ? '1.0000' : $effectiveRatio;
    }

    private function calculateFullLineCommission(InvoiceItem $item, Employee $employee): string
    {
        if ($employee->commission_type === CommissionType::PercentageLabor) {
            return $this->calculator->percentage(
                $this->calculator->roundTotal($item->line_total),
                $employee->commission_value,
                DecimalCalculator::SCALE_TOTAL,
            );
        }

        if ($employee->commission_type === CommissionType::FixedPerService) {
            return $this->calculator->roundTotal($employee->commission_value);
        }

        return '0.00';
    }
}
