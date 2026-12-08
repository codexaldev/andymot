<?php

declare(strict_types=1);

namespace App\Http\Controllers\Billing;

use App\Enums\DocumentSeriesType;
use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\AllocatePaymentRequest;
use App\Http\Requests\Billing\StoreCustomerPaymentRequest;
use App\Http\Requests\Billing\StoreSupplierPaymentRequest;
use App\Http\Requests\Billing\VoidPaymentRequest;
use App\Models\Bank;
use App\Models\CashRegister;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Models\YapeAccount;
use App\Services\Billing\InvoiceBalanceService;
use App\Services\Billing\PaymentService;
use App\Services\Cash\CashRegisterService;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService,
        private readonly InvoiceBalanceService $balanceService,
        private readonly CashRegisterService $cashRegisterService,
        private readonly BranchContext $branchContext,
        private readonly DecimalCalculator $calculator,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', Payment::class)) {
            abort(403, 'No tienes permisos para consultar el historial de pagos.');
        }

        $direction = is_string($request->query('direction')) ? trim($request->query('direction')) : '';
        $status = is_string($request->query('status')) ? trim($request->query('status')) : '';
        $method = is_string($request->query('payment_method')) ? trim($request->query('payment_method')) : '';
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';

        $query = Payment::query()
            ->with([
                'branch:id,code,name',
                'client:id,document_number,full_name',
                'supplier:id,ruc,business_name',
                'serviceOrder' => static function ($q): void {
                    $q->withoutBranchScope()->select(['id', 'branch_id', 'order_code']);
                },
                'bank:id,code,short_name',
                'yapeAccount:id,provider,alias,phone_number',
                'recorder:id,name',
                'voider:id,name',
                'allocations' => static function ($q): void {
                    $q->withoutBranchScope()->with([
                        'invoice' => static function ($invQ): void {
                            $invQ->withoutBranchScope()->select(['id', 'branch_id', 'full_number', 'total']);
                        },
                        'purchase' => static function ($purQ): void {
                            $purQ->withoutBranchScope()->select(['id', 'branch_id', 'document_series', 'document_number', 'total_pen']);
                        },
                    ]);
                },
            ])
            ->orderByDesc('paid_at')
            ->orderByDesc('id');

        if ($direction !== '') {
            $query->where('direction', $direction);
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($method !== '') {
            $query->where('payment_method', $method);
        }

        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(static function ($q) use ($term): void {
                $q->where('payment_code', 'like', $term)
                    ->orWhere('reference_number', 'like', $term)
                    ->orWhereHas('client', static function ($cq) use ($term): void {
                        $cq->where('full_name', 'like', $term)->orWhere('document_number', 'like', $term);
                    })
                    ->orWhereHas('supplier', static function ($sq) use ($term): void {
                        $sq->where('business_name', 'like', $term)->orWhere('ruc', 'like', $term);
                    });
            });
        }

        $timezone = (string) config('app.timezone', 'America/Lima');
        $paginator = $query->paginate(20)->withQueryString();
        $summaries = $this->balanceService->summarizePayments($paginator->items());

        $paginator->through(static function (Payment $payment) use ($timezone, $summaries): array {
            $summary = $summaries[$payment->id] ?? ['allocated_amount' => '0.00', 'unallocated_amount' => '0.00'];

            return [
                'id' => $payment->id,
                'branch_code' => $payment->branch->code,
                'branch_name' => $payment->branch->name,
                'payment_code' => $payment->payment_code,
                'direction' => $payment->direction->value,
                'target_type' => $payment->target_type->value,
                'payment_method' => $payment->payment_method->value,
                'status' => $payment->status->value,
                'currency_code' => $payment->currency_code->value,
                'currency_symbol' => $payment->currency_code->symbol(),
                'exchange_rate' => $payment->exchange_rate,
                'amount' => $payment->amount,
                'amount_pen' => $payment->amount_pen,
                'allocated_amount' => $summary['allocated_amount'],
                'unallocated_amount' => $summary['unallocated_amount'],
                'reference_number' => $payment->reference_number ?? '',
                'paid_at' => $payment->paid_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'party_name' => $payment->client instanceof Client
                    ? $payment->client->full_name
                    : ($payment->supplier instanceof Supplier ? $payment->supplier->business_name : '—'),
                'party_document' => $payment->client instanceof Client
                    ? $payment->client->document_number
                    : ($payment->supplier instanceof Supplier ? $payment->supplier->ruc : ''),
                'client_id' => $payment->client_id,
                'service_order_id' => $payment->service_order_id,
                'service_order_code' => $payment->serviceOrder?->order_code,
                'account_label' => $payment->bank !== null
                    ? "{$payment->bank->short_name} ({$payment->bank->code})"
                    : ($payment->yapeAccount !== null ? "{$payment->yapeAccount->alias} ({$payment->yapeAccount->phone_number})" : ''),
                'recorder_name' => $payment->recorder->name,
                'voider_name' => $payment->voider?->name,
                'voided_at' => $payment->voided_at?->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'void_reason' => $payment->void_reason,
                'notes' => $payment->notes ?? '',
                'allocations' => $payment->allocations->map(static fn (PaymentAllocation $alloc): array => [
                    'id' => $alloc->id,
                    'invoice_id' => $alloc->invoice_id,
                    'purchase_id' => $alloc->purchase_id,
                    'document_number' => $alloc->invoice instanceof Invoice
                        ? $alloc->invoice->full_number
                        : ($alloc->purchase instanceof Purchase ? $alloc->purchase->fullDocumentNumber() : '—'),
                    'amount' => $alloc->amount,
                    'allocated_at' => $alloc->allocated_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                ])->values()->all(),
            ];
        });

        // Open same-branch invoices for quick allocation / new payment dialogs
        $isBranchScoped = $this->branchContext->isBranchScoped();
        $openInvoices = [];
        if ($isBranchScoped) {
            $candidates = Invoice::query()
                ->where('status', InvoiceStatus::Issued->value)
                ->where('document_type', '!=', DocumentSeriesType::Quote->value)
                ->orderByDesc('issued_at')
                ->limit(100)
                ->get();

            $invSummaries = $this->balanceService->summarizeInvoices($candidates);
            foreach ($candidates as $inv) {
                $bal = $invSummaries[$inv->id]['balance_due'];
                if ($this->calculator->isPositive($bal)) {
                    $openInvoices[] = [
                        'id' => $inv->id,
                        'full_number' => $inv->full_number,
                        'client_id' => $inv->client_id,
                        'client_name' => $inv->client_name,
                        'total' => $inv->total,
                        'balance_due' => $bal,
                        'due_date' => $inv->due_date?->format('d-m-Y'),
                    ];
                }
            }
        }

        $clients = Client::query()
            ->where('is_active', true)
            ->orderBy('full_name')
            ->limit(100)
            ->get(['id', 'document_number', 'full_name'])
            ->map(static fn (Client $c): array => [
                'id' => $c->id,
                'document_number' => $c->document_number,
                'full_name' => $c->full_name,
            ])
            ->values()
            ->all();

        $banks = Bank::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'short_name', 'currency_code'])
            ->map(static fn (Bank $b): array => [
                'id' => $b->id,
                'code' => $b->code,
                'short_name' => $b->short_name,
                'currency_code' => $b->currency_code->value,
            ])->values()->all();

        $yapeAccounts = YapeAccount::query()->where('is_active', true)->orderBy('provider')->orderBy('alias')
            ->get(['id', 'provider', 'alias', 'phone_number'])
            ->map(static fn (YapeAccount $a): array => [
                'id' => $a->id,
                'provider' => $a->provider->value,
                'alias' => $a->alias,
                'phone_number' => $a->phone_number,
            ])->values()->all();

        $activeBranchId = $this->branchContext->branchId();
        $openRegister = $activeBranchId !== null
            ? $this->cashRegisterService->findOpenRegisterForBranch($activeBranchId)
            : null;

        return Inertia::render('billing/payments', [
            'payments' => $paginator,
            'openInvoices' => $openInvoices,
            'clients' => $clients,
            'banks' => $banks,
            'yapeAccounts' => $yapeAccounts,
            'openCashRegister' => $openRegister instanceof CashRegister ? [
                'id' => $openRegister->id,
                'register_code' => $openRegister->register_code,
            ] : null,
            'canCreate' => $actor->can('create', Payment::class),
            'canVoid' => $actor->can('payments.void') && $isBranchScoped,
            'filters' => [
                'direction' => $direction,
                'status' => $status,
                'payment_method' => $method,
                'search' => $search,
            ],
        ]);
    }

    public function storeCustomer(StoreCustomerPaymentRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $payment = $this->paymentService->recordCustomerPayment($actor, $request->validated());

        return redirect()
            ->back()
            ->with('success', "Pago {$payment->payment_code} por S/ {$payment->amount_pen} registrado correctamente.");
    }

    public function storeSupplier(StoreSupplierPaymentRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $payment = $this->paymentService->recordSupplierPayment($actor, $request->validated());

        return redirect()
            ->back()
            ->with('success', "Abono a proveedor {$payment->payment_code} por S/ {$payment->amount_pen} registrado correctamente.");
    }

    public function allocate(AllocatePaymentRequest $request, Payment $payment): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var list<array<string, mixed>> $allocations */
        $allocations = $request->validated('allocations', []);
        $notes = $request->filled('notes') ? $request->string('notes')->toString() : null;

        $updated = $this->paymentService->allocateCustomerPayment($actor, $payment, $allocations, $notes);

        return redirect()
            ->back()
            ->with('success', "Pago {$updated->payment_code} imputado correctamente.");
    }

    public function void(VoidPaymentRequest $request, Payment $payment): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $voided = $this->paymentService->voidPayment($actor, $payment, $request->string('void_reason')->toString());

        return redirect()
            ->back()
            ->with('success', "Pago {$voided->payment_code} anulado y auditado correctamente.");
    }
}
