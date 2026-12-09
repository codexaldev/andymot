<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\CashMovementType;
use App\Enums\CashRegisterStatus;
use App\Enums\DocumentSeriesType;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentCondition;
use App\Enums\PaymentDirection;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PurchaseDocumentType;
use App\Enums\ReminderStatus;
use App\Enums\ServiceOrderItemType;
use App\Enums\ServiceOrderStatus;
use App\Models\BranchStock;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceReturn;
use App\Models\MechanicCommission;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\ServiceOrder;
use App\Models\ServiceReminder;
use App\Models\User;
use App\Services\Billing\InvoiceBalanceService;
use App\Services\CompanySettingsService;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Computes branch-scoped or read-only global operational & financial Dashboard KPIs and charts
 * using strict brick/math arithmetic (R-BR-03..04 / R-FIN-01..02 / R-TAX-02 / CA-10-01).
 */
final readonly class DashboardMetricsService
{
    public function __construct(
        private BranchContext $branchContext,
        private CompanySettingsService $companySettingsService,
        private InvoiceBalanceService $balanceService,
        private DecimalCalculator $calculator,
    ) {}

    /**
     * @return array{
     *     filters: array{date_from: string, date_to: string, is_global: bool},
     *     kpis: array{
     *         in_patio_count: int,
     *         ready_count: int,
     *         low_stock_count: int,
     *         overdue_reminders_count: int,
     *         receivables_total: string,
     *         payables_total: string,
     *         today_cash_balance: string,
     *         today_cash_inflows: string,
     *         sales_total: string,
     *         referential_igv: ?array{
     *             sales_igv: string,
     *             purchases_igv_credit: string,
     *             estimated_net_igv: string
     *         }
     *     },
     *     charts: array{
     *         sales_evolution: list<array{
     *             date: string,
     *             label: string,
     *             boleta: float,
     *             factura: float,
     *             internal_sale_note: float
     *         }>,
     *         payment_mix: array{
     *             cash_condition: float,
     *             credit_condition: float,
     *             methods: list<array{method: string, amount: float}>
     *         },
     *         parts_vs_labor: array{
     *             parts_total: string,
     *             labor_total: string,
     *             internal_cost_total: ?string,
     *             estimated_profit: ?string,
     *             can_view_profit: bool
     *         },
     *         mechanic_performance: list<array{
     *             employee_id: int,
     *             employee_name: string,
     *             orders_count: int,
     *             labor_total: float,
     *             commission_total: float
     *         }>
     *     }
     * }
     */
    public function build(User $actor, ?string $dateFromInput = null, ?string $dateToInput = null): array
    {
        $timezone = (string) config('app.timezone', 'America/Lima');
        $today = CarbonImmutable::now($timezone);

        $dateFrom = $this->parseDate($dateFromInput, $today->subDays(29)->startOfDay(), $timezone);
        $dateTo = $this->parseDate($dateToInput, $today->endOfDay(), $timezone)->endOfDay();

        if ($dateFrom->greaterThan($dateTo)) {
            [$dateFrom, $dateTo] = [$dateTo->startOfDay(), $dateFrom->endOfDay()];
        }

        $branchId = $this->branchContext->isBranchScoped() ? $this->branchContext->branchId() : null;
        $company = $this->companySettingsService->getSetting();
        $discriminatesIgv = $company->tax_regime->discriminatesIgv();
        $canViewProfit = $actor->isGeneralAdmin();

        $inPatioCount = ServiceOrder::query()
            ->withoutBranchScope()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->whereIn('status', [
                ServiceOrderStatus::Received->value,
                ServiceOrderStatus::InProgress->value,
                ServiceOrderStatus::WaitingParts->value,
                ServiceOrderStatus::WaitingApproval->value,
            ])
            ->count();

        $readyCount = ServiceOrder::query()
            ->withoutBranchScope()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->where('status', ServiceOrderStatus::Ready->value)
            ->count();

        $lowStockCount = BranchStock::query()
            ->withoutBranchScope()
            ->join('products', 'products.id', '=', 'branch_stocks.product_id')
            ->when($branchId !== null, static fn ($q) => $q->where('branch_stocks.branch_id', $branchId))
            ->where('products.is_active', true)
            ->where('products.minimum_stock', '>', 0)
            ->whereColumn('branch_stocks.available_stock', '<=', 'products.minimum_stock')
            ->count();

        $overdueRemindersCount = ServiceReminder::query()
            ->withoutBranchScope()
            ->join('vehicles', 'vehicles.id', '=', 'service_reminders.vehicle_id')
            ->when($branchId !== null, static fn ($q) => $q->where('service_reminders.branch_id', $branchId))
            ->whereIn('service_reminders.status', [ReminderStatus::Pending->value, ReminderStatus::Sent->value])
            ->where(static function ($q) use ($today): void {
                $q->whereDate('service_reminders.due_at', '<=', $today->toDateString())
                    ->orWhere(static function ($kmQ): void {
                        $kmQ->whereNotNull('service_reminders.due_mileage_km')
                            ->whereColumn('vehicles.current_odometer_km', '>=', 'service_reminders.due_mileage_km');
                    });
            })
            ->count();

        $openInvoices = Invoice::query()
            ->withoutBranchScope()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->where('status', InvoiceStatus::Issued->value)
            ->where('document_type', '!=', DocumentSeriesType::Quote->value)
            ->get();

        $invoiceSummaries = $this->balanceService->summarizeInvoices($openInvoices);
        $receivableParts = [];
        foreach ($invoiceSummaries as $summary) {
            if ($this->calculator->isPositive($summary['balance_due'])) {
                $receivableParts[] = $summary['balance_due'];
            }
        }
        $receivablesTotal = $this->calculator->sum($receivableParts, DecimalCalculator::SCALE_TOTAL);

        $openPurchases = Purchase::query()
            ->withoutBranchScope()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->where('status', 'posted')
            ->get();

        $purchaseSummaries = $this->balanceService->summarizePurchases($openPurchases);
        $payableParts = [];
        foreach ($purchaseSummaries as $summary) {
            if ($this->calculator->isPositive($summary['balance_due_pen'])) {
                $payableParts[] = $summary['balance_due_pen'];
            }
        }
        $payablesTotal = $this->calculator->sum($payableParts, DecimalCalculator::SCALE_TOTAL);

        [$todayCashBalance, $todayCashInflows] = $this->computeTodayCash($branchId, $today);

        $periodInvoices = Invoice::query()
            ->withoutBranchScope()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->where('status', InvoiceStatus::Issued->value)
            ->where('document_type', '!=', DocumentSeriesType::Quote->value)
            ->whereBetween('issued_at', [$dateFrom->utc(), $dateTo->utc()])
            ->orderBy('issued_at')
            ->get();

        $salesTotal = $this->computeNetSalesTotal($periodInvoices);
        $referentialIgv = $discriminatesIgv
            ? $this->computeReferentialIgv($branchId, $dateFrom, $dateTo, $periodInvoices)
            : null;

        return [
            'filters' => [
                'date_from' => $dateFrom->toDateString(),
                'date_to' => $dateTo->toDateString(),
                'is_global' => $branchId === null,
            ],
            'kpis' => [
                'in_patio_count' => $inPatioCount,
                'ready_count' => $readyCount,
                'low_stock_count' => $lowStockCount,
                'overdue_reminders_count' => $overdueRemindersCount,
                'receivables_total' => $receivablesTotal,
                'payables_total' => $payablesTotal,
                'today_cash_balance' => $todayCashBalance,
                'today_cash_inflows' => $todayCashInflows,
                'sales_total' => $salesTotal,
                'referential_igv' => $referentialIgv,
            ],
            'charts' => [
                'sales_evolution' => $this->buildSalesEvolution($periodInvoices, $timezone),
                'payment_mix' => $this->buildPaymentMix($branchId, $dateFrom, $dateTo, $periodInvoices),
                'parts_vs_labor' => $this->buildPartsVsLabor($branchId, $dateFrom, $dateTo, $canViewProfit),
                'mechanic_performance' => $this->buildMechanicPerformance($branchId, $dateFrom, $dateTo),
            ],
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function computeTodayCash(?int $branchId, CarbonImmutable $today): array
    {
        $openRegisters = CashRegister::query()
            ->withoutBranchScope()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->where('status', CashRegisterStatus::Open->value)
            ->get();

        $openingParts = [];
        foreach ($openRegisters as $reg) {
            $openingParts[] = $this->calculator->roundTotal($reg->opening_amount);
        }

        $todayStart = $today->startOfDay()->utc();
        $todayEnd = $today->endOfDay()->utc();

        $inflowsQuery = CashMovement::query()
            ->withoutBranchScope()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('occurred_at', [$todayStart, $todayEnd])
            ->whereIn('movement_type', [
                CashMovementType::CustomerCashIn->value,
                CashMovementType::ManualIn->value,
            ]);

        $todayInflows = $this->calculator->roundTotal((string) ($inflowsQuery->sum('amount') ?: '0'));

        if ($openRegisters->isEmpty()) {
            $outflowsToday = (string) (CashMovement::query()
                ->withoutBranchScope()
                ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
                ->whereBetween('occurred_at', [$todayStart, $todayEnd])
                ->whereIn('movement_type', [
                    CashMovementType::SupplierCashOut->value,
                    CashMovementType::CustomerRefundOut->value,
                    CashMovementType::ManualOut->value,
                    CashMovementType::PaymentVoidReversal->value,
                ])
                ->sum('amount') ?: '0');

            return [
                $this->calculator->subtract($todayInflows, $this->calculator->roundTotal($outflowsToday), DecimalCalculator::SCALE_TOTAL),
                $todayInflows,
            ];
        }

        $registerIds = $openRegisters->pluck('id')->all();
        $openIn = (string) (CashMovement::query()
            ->withoutBranchScope()
            ->whereIn('cash_register_id', $registerIds)
            ->whereIn('movement_type', [CashMovementType::CustomerCashIn->value, CashMovementType::ManualIn->value])
            ->sum('amount') ?: '0');

        $openOut = (string) (CashMovement::query()
            ->withoutBranchScope()
            ->whereIn('cash_register_id', $registerIds)
            ->whereIn('movement_type', [
                CashMovementType::SupplierCashOut->value,
                CashMovementType::CustomerRefundOut->value,
                CashMovementType::ManualOut->value,
                CashMovementType::PaymentVoidReversal->value,
            ])
            ->sum('amount') ?: '0');

        $balance = $this->calculator->subtract(
            $this->calculator->add($this->calculator->sum($openingParts, DecimalCalculator::SCALE_TOTAL), $this->calculator->roundTotal($openIn), DecimalCalculator::SCALE_TOTAL),
            $this->calculator->roundTotal($openOut),
            DecimalCalculator::SCALE_TOTAL,
        );

        return [$balance, $todayInflows];
    }

    /**
     * @param  Collection<int, Invoice>  $invoices
     */
    private function computeNetSalesTotal(Collection $invoices): string
    {
        $positive = [];
        $negative = [];

        foreach ($invoices as $invoice) {
            $penTotal = $this->toPen($invoice->total, $invoice->exchange_rate);
            if ($invoice->document_type->isCreditNote()) {
                $negative[] = $penTotal;
            } else {
                $positive[] = $penTotal;
            }
        }

        return $this->calculator->subtract(
            $this->calculator->sum($positive, DecimalCalculator::SCALE_TOTAL),
            $this->calculator->sum($negative, DecimalCalculator::SCALE_TOTAL),
            DecimalCalculator::SCALE_TOTAL,
        );
    }

    /**
     * Referential IGV (CA-10-01):
     * - Sales IGV: issued Boleta + Factura + Debit Notes - Credit Notes (and taxed internal returns).
     * - Purchases IGV credit: posted purchases with is_tax_credit_eligible = true (Factura + DebitNote - CreditNote - proportional PurchaseReturns).
     *
     * @param  Collection<int, Invoice>  $periodInvoices
     * @return array{sales_igv: string, purchases_igv_credit: string, estimated_net_igv: string}
     */
    private function computeReferentialIgv(
        ?int $branchId,
        CarbonImmutable $dateFrom,
        CarbonImmutable $dateTo,
        Collection $periodInvoices,
    ): array {
        $salesPositive = [];
        $salesNegative = [];

        foreach ($periodInvoices as $invoice) {
            $taxPen = $this->toPen($invoice->tax_amount, $invoice->exchange_rate);
            if (! $this->calculator->isPositive($taxPen)) {
                continue;
            }

            if ($invoice->document_type->isCreditNote()) {
                $salesNegative[] = $taxPen;
            } else {
                $salesPositive[] = $taxPen;
            }
        }

        // Subtract proportional IGV from internal invoice returns if origin invoice had IGV
        $periodReturns = InvoiceReturn::query()
            ->withoutBranchScope()
            ->with(['invoice' => static fn ($q) => $q->withoutBranchScope()])
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('returned_at', [$dateFrom->utc(), $dateTo->utc()])
            ->get();

        foreach ($periodReturns as $ret) {
            $origin = $ret->invoice;
            if ($this->calculator->isPositive($origin->tax_amount) && $this->calculator->isPositive($origin->total)) {
                $ratio = $this->calculator->divide($ret->total_amount, $origin->total, DecimalCalculator::SCALE_UNIT);
                $returnIgv = $this->calculator->multiply(
                    $this->toPen($origin->tax_amount, $origin->exchange_rate),
                    $ratio,
                    DecimalCalculator::SCALE_TOTAL,
                );
                $salesNegative[] = $returnIgv;
            }
        }

        $salesIgv = $this->calculator->subtract(
            $this->calculator->sum($salesPositive, DecimalCalculator::SCALE_TOTAL),
            $this->calculator->sum($salesNegative, DecimalCalculator::SCALE_TOTAL),
            DecimalCalculator::SCALE_TOTAL,
        );

        // Purchases tax credit: strictly where is_tax_credit_eligible = true
        $eligiblePurchases = Purchase::query()
            ->withoutBranchScope()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->where('status', 'posted')
            ->where('is_tax_credit_eligible', true)
            ->whereBetween('issued_at', [$dateFrom->toDateString(), $dateTo->toDateString()])
            ->get();

        $creditPositive = [];
        $creditNegative = [];

        foreach ($eligiblePurchases as $purchase) {
            $taxPen = $this->toPen($purchase->tax_amount, $purchase->exchange_rate);
            if (! $this->calculator->isPositive($taxPen)) {
                continue;
            }

            if ($purchase->document_type === PurchaseDocumentType::CreditNote) {
                $creditNegative[] = $taxPen;
            } else {
                $creditPositive[] = $taxPen;
            }
        }

        // Subtract proportional tax credit from supplier returns against tax-credit-eligible purchases
        $purchaseReturns = PurchaseReturn::query()
            ->withoutBranchScope()
            ->with(['purchase' => static fn ($q) => $q->withoutBranchScope()])
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('returned_at', [$dateFrom->utc(), $dateTo->utc()])
            ->get();

        foreach ($purchaseReturns as $pReturn) {
            $originPurchase = $pReturn->purchase;
            if (
                $originPurchase->is_tax_credit_eligible
                && $this->calculator->isPositive($originPurchase->tax_amount)
                && $this->calculator->isPositive($originPurchase->total_pen)
            ) {
                $ratio = $this->calculator->divide($pReturn->return_total_pen, $originPurchase->total_pen, DecimalCalculator::SCALE_UNIT);
                $returnTaxPen = $this->calculator->multiply(
                    $this->toPen($originPurchase->tax_amount, $originPurchase->exchange_rate),
                    $ratio,
                    DecimalCalculator::SCALE_TOTAL,
                );
                $creditNegative[] = $returnTaxPen;
            }
        }

        $purchasesIgvCredit = $this->calculator->subtract(
            $this->calculator->sum($creditPositive, DecimalCalculator::SCALE_TOTAL),
            $this->calculator->sum($creditNegative, DecimalCalculator::SCALE_TOTAL),
            DecimalCalculator::SCALE_TOTAL,
        );

        $estimatedNetIgv = $this->calculator->subtract(
            $salesIgv,
            $purchasesIgvCredit,
            DecimalCalculator::SCALE_TOTAL,
        );

        return [
            'sales_igv' => $salesIgv,
            'purchases_igv_credit' => $purchasesIgvCredit,
            'estimated_net_igv' => $estimatedNetIgv,
        ];
    }

    /**
     * @param  Collection<int, Invoice>  $invoices
     * @return list<array{date: string, label: string, boleta: float, factura: float, internal_sale_note: float}>
     */
    private function buildSalesEvolution(Collection $invoices, string $timezone): array
    {
        /** @var array<string, array{boleta: string, factura: string, internal_sale_note: string}> $buckets */
        $buckets = [];

        foreach ($invoices as $invoice) {
            if (! in_array($invoice->document_type, [
                DocumentSeriesType::Boleta,
                DocumentSeriesType::Factura,
                DocumentSeriesType::InternalSaleNote,
            ], true)) {
                continue;
            }

            $dateKey = CarbonImmutable::parse($invoice->issued_at)->timezone($timezone)->toDateString();
            $buckets[$dateKey] ??= [
                'boleta' => '0.00',
                'factura' => '0.00',
                'internal_sale_note' => '0.00',
            ];

            $typeKey = $invoice->document_type->value;
            $pen = $this->toPen($invoice->total, $invoice->exchange_rate);
            $buckets[$dateKey][$typeKey] = $this->calculator->add($buckets[$dateKey][$typeKey], $pen, DecimalCalculator::SCALE_TOTAL);
        }

        ksort($buckets);

        $series = [];
        foreach ($buckets as $date => $vals) {
            $series[] = [
                'date' => $date,
                'label' => CarbonImmutable::parse($date, $timezone)->format('d/m'),
                'boleta' => (float) $vals['boleta'],
                'factura' => (float) $vals['factura'],
                'internal_sale_note' => (float) $vals['internal_sale_note'],
            ];
        }

        return $series;
    }

    /**
     * @param  Collection<int, Invoice>  $periodInvoices
     * @return array{cash_condition: float, credit_condition: float, methods: list<array{method: string, amount: float}>}
     */
    private function buildPaymentMix(
        ?int $branchId,
        CarbonImmutable $dateFrom,
        CarbonImmutable $dateTo,
        Collection $periodInvoices,
    ): array {
        $cashTotal = '0.00';
        $creditTotal = '0.00';

        foreach ($periodInvoices as $invoice) {
            if ($invoice->document_type->isCreditNote()) {
                continue;
            }

            $pen = $this->toPen($invoice->total, $invoice->exchange_rate);
            if ($invoice->payment_condition === PaymentCondition::Credit) {
                $creditTotal = $this->calculator->add($creditTotal, $pen, DecimalCalculator::SCALE_TOTAL);
            } else {
                $cashTotal = $this->calculator->add($cashTotal, $pen, DecimalCalculator::SCALE_TOTAL);
            }
        }

        $methodRows = Payment::query()
            ->withoutBranchScope()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->where('status', PaymentStatus::Active->value)
            ->where('direction', PaymentDirection::In->value)
            ->whereBetween('paid_at', [$dateFrom->utc(), $dateTo->utc()])
            ->select(['payment_method', DB::raw('SUM(amount_pen) as total_pen')])
            ->groupBy('payment_method')
            ->get();

        $methodsMap = [];
        foreach (PaymentMethod::cases() as $m) {
            $methodsMap[$m->value] = '0.00';
        }

        foreach ($methodRows as $row) {
            $method = (string) $row->payment_method->value;
            $raw = $row->getAttribute('total_pen');
            $methodsMap[$method] = $this->calculator->roundTotal(is_scalar($raw) ? (string) $raw : '0');
        }

        $methods = [];
        foreach ($methodsMap as $method => $amount) {
            $methods[] = [
                'method' => $method,
                'amount' => (float) $amount,
            ];
        }

        return [
            'cash_condition' => (float) $cashTotal,
            'credit_condition' => (float) $creditTotal,
            'methods' => $methods,
        ];
    }

    /**
     * @return array{
     *     parts_total: string,
     *     labor_total: string,
     *     internal_cost_total: ?string,
     *     estimated_profit: ?string,
     *     can_view_profit: bool
     * }
     */
    private function buildPartsVsLabor(
        ?int $branchId,
        CarbonImmutable $dateFrom,
        CarbonImmutable $dateTo,
        bool $canViewProfit,
    ): array {
        $items = InvoiceItem::query()
            ->withoutBranchScope()
            ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->when($branchId !== null, static fn ($q) => $q->where('invoice_items.branch_id', $branchId))
            ->where('invoices.status', InvoiceStatus::Issued->value)
            ->where('invoices.document_type', '!=', DocumentSeriesType::Quote->value)
            ->whereBetween('invoices.issued_at', [$dateFrom->utc(), $dateTo->utc()])
            ->get([
                'invoice_items.item_type',
                'invoice_items.line_total',
                'invoice_items.internal_cost',
                'invoices.document_type',
                'invoices.exchange_rate',
            ]);

        $partsPositive = [];
        $partsNegative = [];
        $laborPositive = [];
        $laborNegative = [];
        $costPositive = [];
        $costNegative = [];

        foreach ($items as $row) {
            $docType = DocumentSeriesType::from((string) $row->getAttribute('document_type'));
            $rate = (string) ($row->getAttribute('exchange_rate') ?? '1.0000');
            $linePen = $this->toPen((string) $row->getAttribute('line_total'), $rate);
            $costPen = $this->calculator->roundTotal((string) ($row->getAttribute('internal_cost') ?? '0'));
            $itemType = $row->item_type;

            if ($itemType === ServiceOrderItemType::Labor) {
                if ($docType->isCreditNote()) {
                    $laborNegative[] = $linePen;
                } else {
                    $laborPositive[] = $linePen;
                }
            } elseif (in_array($itemType, [ServiceOrderItemType::PartStock, ServiceOrderItemType::PartExternal], true)) {
                if ($docType->isCreditNote()) {
                    $partsNegative[] = $linePen;
                    $costNegative[] = $costPen;
                } else {
                    $partsPositive[] = $linePen;
                    $costPositive[] = $costPen;
                }
            }
        }

        $partsTotal = $this->calculator->subtract(
            $this->calculator->sum($partsPositive, DecimalCalculator::SCALE_TOTAL),
            $this->calculator->sum($partsNegative, DecimalCalculator::SCALE_TOTAL),
            DecimalCalculator::SCALE_TOTAL,
        );

        $laborTotal = $this->calculator->subtract(
            $this->calculator->sum($laborPositive, DecimalCalculator::SCALE_TOTAL),
            $this->calculator->sum($laborNegative, DecimalCalculator::SCALE_TOTAL),
            DecimalCalculator::SCALE_TOTAL,
        );

        $internalCostTotal = null;
        $estimatedProfit = null;

        if ($canViewProfit) {
            $internalCostTotal = $this->calculator->subtract(
                $this->calculator->sum($costPositive, DecimalCalculator::SCALE_TOTAL),
                $this->calculator->sum($costNegative, DecimalCalculator::SCALE_TOTAL),
                DecimalCalculator::SCALE_TOTAL,
            );
            $grossSales = $this->calculator->add($partsTotal, $laborTotal, DecimalCalculator::SCALE_TOTAL);
            $estimatedProfit = $this->calculator->subtract($grossSales, $internalCostTotal, DecimalCalculator::SCALE_TOTAL);
        }

        return [
            'parts_total' => $partsTotal,
            'labor_total' => $laborTotal,
            'internal_cost_total' => $internalCostTotal,
            'estimated_profit' => $estimatedProfit,
            'can_view_profit' => $canViewProfit,
        ];
    }

    /**
     * @return list<array{employee_id: int, employee_name: string, orders_count: int, labor_total: float, commission_total: float}>
     */
    private function buildMechanicPerformance(
        ?int $branchId,
        CarbonImmutable $dateFrom,
        CarbonImmutable $dateTo,
    ): array {
        $laborRows = InvoiceItem::query()
            ->withoutBranchScope()
            ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->join('employees', 'employees.id', '=', 'invoice_items.employee_id')
            ->when($branchId !== null, static fn ($q) => $q->where('invoice_items.branch_id', $branchId))
            ->where('invoice_items.item_type', ServiceOrderItemType::Labor->value)
            ->whereNotNull('invoice_items.employee_id')
            ->where('invoices.status', InvoiceStatus::Issued->value)
            ->whereNotIn('invoices.document_type', [
                DocumentSeriesType::Quote->value,
                DocumentSeriesType::CreditNoteFactura->value,
                DocumentSeriesType::CreditNoteBoleta->value,
            ])
            ->whereBetween('invoices.issued_at', [$dateFrom->utc(), $dateTo->utc()])
            ->select([
                'invoice_items.employee_id',
                'employees.full_name as employee_name',
                DB::raw('COUNT(DISTINCT invoices.service_order_id) as orders_count'),
                DB::raw('SUM(invoice_items.line_total) as labor_total'),
            ])
            ->groupBy('invoice_items.employee_id', 'employees.full_name')
            ->orderByDesc('labor_total')
            ->limit(10)
            ->get();

        $commissionRows = MechanicCommission::query()
            ->withoutBranchScope()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('occurred_at', [$dateFrom->utc(), $dateTo->utc()])
            ->select(['employee_id', DB::raw('SUM(commission_amount) as net_commission')])
            ->groupBy('employee_id')
            ->get()
            ->keyBy('employee_id');

        $result = [];
        foreach ($laborRows as $row) {
            $empId = (int) $row->employee_id;
            $rawComm = $commissionRows->get($empId)?->getAttribute('net_commission');
            $commTotal = $this->calculator->roundTotal(is_scalar($rawComm) ? (string) $rawComm : '0');
            $rawLabor = $row->getAttribute('labor_total');
            $laborTotal = $this->calculator->roundTotal(is_scalar($rawLabor) ? (string) $rawLabor : '0');

            $result[] = [
                'employee_id' => $empId,
                'employee_name' => (string) $row->getAttribute('employee_name'),
                'orders_count' => (int) $row->getAttribute('orders_count'),
                'labor_total' => (float) $laborTotal,
                'commission_total' => (float) $commTotal,
            ];
        }

        // Also include mechanics who only had commission entries (e.g. reversal-only in period)
        foreach ($commissionRows as $empId => $cRow) {
            if (collect($result)->contains('employee_id', (int) $empId)) {
                continue;
            }
            $empName = (string) (DB::table('employees')->where('id', (int) $empId)->value('full_name') ?? 'Mecánico');
            $rawComm = $cRow->getAttribute('net_commission');
            $commTotal = $this->calculator->roundTotal(is_scalar($rawComm) ? (string) $rawComm : '0');
            if ($this->calculator->isZero($commTotal)) {
                continue;
            }
            $result[] = [
                'employee_id' => (int) $empId,
                'employee_name' => $empName,
                'orders_count' => 0,
                'labor_total' => 0.0,
                'commission_total' => (float) $commTotal,
            ];
        }

        return $result;
    }

    private function toPen(string $amount, string $exchangeRate): string
    {
        if ($this->calculator->compare($exchangeRate, '1.0000') === 0) {
            return $this->calculator->roundTotal($amount);
        }

        return $this->calculator->multiply($amount, $exchangeRate, DecimalCalculator::SCALE_TOTAL);
    }

    private function parseDate(?string $input, CarbonImmutable $fallback, string $timezone): CarbonImmutable
    {
        if (! is_string($input) || trim($input) === '') {
            return $fallback;
        }

        try {
            return CarbonImmutable::parse(trim($input), $timezone)->startOfDay();
        } catch (\Throwable) {
            return $fallback;
        }
    }
}
