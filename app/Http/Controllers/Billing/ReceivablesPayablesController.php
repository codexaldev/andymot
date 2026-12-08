<?php

declare(strict_types=1);

namespace App\Http\Controllers\Billing;

use App\Enums\DocumentSeriesType;
use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Models\Bank;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\User;
use App\Models\YapeAccount;
use App\Services\Billing\InvoiceBalanceService;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ReceivablesPayablesController extends Controller
{
    public function __construct(
        private readonly InvoiceBalanceService $balanceService,
        private readonly BranchContext $branchContext,
        private readonly DecimalCalculator $calculator,
    ) {}

    public function receivables(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('receivables.view')) {
            abort(403, 'No tienes permisos para consultar Cuentas por Cobrar (CxC).');
        }

        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $onlyOverdue = $request->query('overdue') === '1';

        $query = Invoice::query()
            ->with([
                'branch:id,code,name',
                'paymentTerm:id,name,days',
                'serviceOrder' => static function ($q): void {
                    $q->withoutBranchScope()->select(['id', 'branch_id', 'order_code']);
                },
            ])
            ->where('status', InvoiceStatus::Issued->value)
            ->where('document_type', '!=', DocumentSeriesType::Quote->value)
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('due_date')
            ->orderByDesc('issued_at');

        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(static function ($q) use ($term): void {
                $q->where('full_number', 'like', $term)
                    ->orWhere('client_name', 'like', $term)
                    ->orWhere('client_document_number', 'like', $term);
            });
        }

        $allCandidates = $query->limit(250)->get();
        $summaries = $this->balanceService->summarizeInvoices($allCandidates);
        $timezone = (string) config('app.timezone', 'America/Lima');
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $dueSoonLimit = $today->addDays(3);

        $rows = [];
        $totalReceivableParts = [];
        $overdueTotalParts = [];
        $overdueCount = 0;
        $dueSoonCount = 0;

        foreach ($allCandidates as $invoice) {
            $summary = $summaries[$invoice->id];
            if (! $this->calculator->isPositive($summary['balance_due'])) {
                continue;
            }

            $isDueSoon = false;
            if (! $summary['is_overdue'] && $invoice->due_date !== null) {
                $dueDate = CarbonImmutable::parse($invoice->due_date->toDateString(), $timezone)->startOfDay();
                $isDueSoon = $dueDate->lessThanOrEqualTo($dueSoonLimit);
            }

            $totalReceivableParts[] = $summary['balance_due'];
            if ($summary['is_overdue']) {
                $overdueTotalParts[] = $summary['balance_due'];
                $overdueCount++;
            } elseif ($isDueSoon) {
                $dueSoonCount++;
            }

            if ($onlyOverdue && ! $summary['is_overdue']) {
                continue;
            }

            $rows[] = [
                'id' => $invoice->id,
                'branch_code' => $invoice->branch->code,
                'branch_name' => $invoice->branch->name,
                'full_number' => $invoice->full_number,
                'origin' => $invoice->origin->value,
                'document_type' => $invoice->document_type->value,
                'payment_condition' => $invoice->payment_condition->value,
                'payment_term_name' => $invoice->paymentTerm?->name,
                'due_date' => $invoice->due_date?->format('d-m-Y'),
                'credit_badge' => $invoice->due_date !== null ? 'CRÉDITO AL: '.$invoice->due_date->format('d-m-Y') : null,
                'is_overdue' => $summary['is_overdue'],
                'days_overdue' => $summary['days_overdue'],
                'is_due_soon' => $isDueSoon,
                'client_id' => $invoice->client_id,
                'client_name' => $invoice->client_name,
                'client_document_number' => $invoice->client_document_number,
                'service_order_code' => $invoice->serviceOrder?->order_code,
                'currency_symbol' => $invoice->currency_code->symbol(),
                'total' => $invoice->total,
                'paid_amount' => $summary['paid_amount'],
                'returned_total' => $summary['returned_total'],
                'balance_due' => $summary['balance_due'],
                'payment_status' => $summary['payment_status']->value,
                'issued_at' => $invoice->issued_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'show_url' => route('invoices.show', $invoice),
            ];
        }

        return Inertia::render('billing/accounts-receivable', [
            'receivables' => $rows,
            'kpis' => [
                'total_receivable' => $this->calculator->sum($totalReceivableParts, DecimalCalculator::SCALE_TOTAL),
                'overdue_total' => $this->calculator->sum($overdueTotalParts, DecimalCalculator::SCALE_TOTAL),
                'overdue_count' => $overdueCount,
                'due_soon_count' => $dueSoonCount,
                'open_count' => count($totalReceivableParts),
            ],
            'banks' => $this->activeBanks(),
            'yapeAccounts' => $this->activeYapeAccounts(),
            'canRecordPayment' => $actor->can('payments.create') && $this->branchContext->isBranchScoped(),
            'filters' => [
                'search' => $search,
                'overdue' => $onlyOverdue,
            ],
        ]);
    }

    public function payables(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('payables.view')) {
            abort(403, 'No tienes permisos para consultar Cuentas por Pagar (CxP).');
        }

        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $onlyOpen = $request->query('open') !== '0';

        $query = Purchase::query()
            ->with([
                'branch:id,code,name',
                'supplier:id,ruc,business_name',
            ])
            ->where('status', 'posted')
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('due_date')
            ->orderByDesc('issued_at');

        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(static function ($q) use ($term): void {
                $q->where('document_series', 'like', $term)
                    ->orWhere('document_number', 'like', $term)
                    ->orWhereHas('supplier', static function ($sq) use ($term): void {
                        $sq->where('business_name', 'like', $term)->orWhere('ruc', 'like', $term);
                    });
            });
        }

        $allPurchases = $query->limit(250)->get();
        $summaries = $this->balanceService->summarizePurchases($allPurchases);

        $rows = [];
        $totalPayableParts = [];
        $overduePayableParts = [];
        $overdueCount = 0;

        foreach ($allPurchases as $purchase) {
            $summary = $summaries[$purchase->id];
            $hasBalance = $this->calculator->isPositive($summary['balance_due_pen']);

            if ($hasBalance) {
                $totalPayableParts[] = $summary['balance_due_pen'];
                if ($summary['is_overdue']) {
                    $overduePayableParts[] = $summary['balance_due_pen'];
                    $overdueCount++;
                }
            }

            if ($onlyOpen && ! $hasBalance) {
                continue;
            }

            $rows[] = [
                'id' => $purchase->id,
                'branch_code' => $purchase->branch->code,
                'branch_name' => $purchase->branch->name,
                'supplier_id' => $purchase->supplier_id,
                'supplier_ruc' => $purchase->supplier->ruc,
                'supplier_name' => $purchase->supplier->business_name,
                'full_document_number' => $purchase->fullDocumentNumber(),
                'document_type' => $purchase->document_type->value,
                'payment_condition' => $purchase->payment_condition->value,
                'issued_at' => $purchase->issued_at->format('d/m/Y'),
                'due_date' => $purchase->due_date?->format('d-m-Y'),
                'is_overdue' => $summary['is_overdue'],
                'days_overdue' => $summary['days_overdue'],
                'total_pen' => $purchase->total_pen,
                'returned_total_pen' => $summary['returned_total_pen'],
                'paid_amount_pen' => $summary['paid_amount_pen'],
                'balance_due_pen' => $summary['balance_due_pen'],
                'payment_status' => $summary['payment_status']->value,
            ];
        }

        return Inertia::render('billing/accounts-payable', [
            'payables' => $rows,
            'kpis' => [
                'total_payable' => $this->calculator->sum($totalPayableParts, DecimalCalculator::SCALE_TOTAL),
                'overdue_total' => $this->calculator->sum($overduePayableParts, DecimalCalculator::SCALE_TOTAL),
                'overdue_count' => $overdueCount,
                'open_count' => count($totalPayableParts),
            ],
            'banks' => $this->activeBanks(),
            'yapeAccounts' => $this->activeYapeAccounts(),
            'canPaySupplier' => $actor->can('payables.pay') && $this->branchContext->isBranchScoped(),
            'filters' => [
                'search' => $search,
                'open' => $onlyOpen,
            ],
        ]);
    }

    /**
     * @return list<array{id: int, code: string, short_name: string, currency_code: string}>
     */
    private function activeBanks(): array
    {
        return array_values(
            Bank::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'code', 'short_name', 'currency_code'])
                ->map(static fn (Bank $b): array => [
                    'id' => $b->id,
                    'code' => $b->code,
                    'short_name' => $b->short_name,
                    'currency_code' => $b->currency_code->value,
                ])
                ->all(),
        );
    }

    /**
     * @return list<array{id: int, provider: string, alias: string, phone_number: string}>
     */
    private function activeYapeAccounts(): array
    {
        return array_values(
            YapeAccount::query()
                ->where('is_active', true)
                ->orderBy('provider')
                ->orderBy('alias')
                ->get(['id', 'provider', 'alias', 'phone_number'])
                ->map(static fn (YapeAccount $a): array => [
                    'id' => $a->id,
                    'provider' => $a->provider->value,
                    'alias' => $a->alias,
                    'phone_number' => $a->phone_number,
                ])
                ->all(),
        );
    }
}
