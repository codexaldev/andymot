<?php

declare(strict_types=1);

namespace App\Http\Controllers\Billing;

use App\Enums\DocumentSeriesType;
use App\Enums\InvoiceElectronicStatus;
use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Models\Bank;
use App\Models\ElectronicDocument;
use App\Models\ElectronicVoidRequest;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceReturn;
use App\Models\InvoiceReturnItem;
use App\Models\PaymentAllocation;
use App\Models\PdfShareLink;
use App\Models\User;
use App\Models\YapeAccount;
use App\Services\Billing\InvoiceBalanceService;
use App\Services\Billing\InvoicePdfService;
use App\Services\Billing\PdfShareLinkService;
use App\Services\Notifications\WhatsappLinkBuilder;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class InvoiceController extends Controller
{
    public function __construct(
        private readonly InvoicePdfService $pdfService,
        private readonly InvoiceBalanceService $balanceService,
        private readonly PdfShareLinkService $pdfShareLinkService,
        private readonly WhatsappLinkBuilder $whatsappLinkBuilder,
        private readonly BranchContext $branchContext,
        private readonly DecimalCalculator $calculator,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', Invoice::class)) {
            abort(403, 'No tienes permisos para consultar comprobantes.');
        }

        $origin = is_string($request->query('origin')) ? trim($request->query('origin')) : '';
        $documentType = is_string($request->query('document_type')) ? trim($request->query('document_type')) : '';
        $status = is_string($request->query('status')) ? trim($request->query('status')) : '';
        $paymentStatus = is_string($request->query('payment_status')) ? trim($request->query('payment_status')) : '';
        $paymentCondition = is_string($request->query('payment_condition')) ? trim($request->query('payment_condition')) : '';
        $dateFrom = is_string($request->query('date_from')) ? trim($request->query('date_from')) : '';
        $dateTo = is_string($request->query('date_to')) ? trim($request->query('date_to')) : '';
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';

        $query = Invoice::query()
            ->with([
                'branch:id,code,name',
                'paymentTerm:id,name,days',
                'serviceOrder' => static function ($q): void {
                    $q->withoutBranchScope()->select(['id', 'branch_id', 'order_code', 'vehicle_id'])->with('vehicle:id,plate,brand,model');
                },
                'issuer:id,name',
                'items' => static function ($q): void {
                    $q->withoutBranchScope()->orderBy('sort_order')->orderBy('id');
                },
                'allocations' => static function ($q): void {
                    $q->withoutBranchScope()
                        ->with([
                            'payment' => static function ($pq): void {
                                $pq->withoutBranchScope()->select(['id', 'branch_id', 'payment_code', 'payment_method', 'status', 'reference_number', 'paid_at']);
                            },
                        ])
                        ->orderBy('allocated_at')
                        ->orderBy('id');
                },
                'returns' => static function ($q): void {
                    $q->withoutBranchScope()->orderByDesc('returned_at');
                },
            ])
            ->orderByDesc('issued_at')
            ->orderByDesc('id');

        if ($origin !== '') {
            $query->where('origin', $origin);
        }

        if ($documentType !== '') {
            $query->where('document_type', $documentType);
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($paymentCondition !== '') {
            $query->where('payment_condition', $paymentCondition);
        }

        if ($dateFrom !== '') {
            $query->whereDate('issued_at', '>=', $dateFrom);
        }

        if ($dateTo !== '') {
            $query->whereDate('issued_at', '<=', $dateTo);
        }

        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(static function ($q) use ($term): void {
                $q->where('full_number', 'like', $term)
                    ->orWhere('client_name', 'like', $term)
                    ->orWhere('client_document_number', 'like', $term)
                    ->orWhereHas('serviceOrder', static function ($orderQuery) use ($term): void {
                        $orderQuery->withoutBranchScope()->where('order_code', 'like', $term);
                    });
            });
        }

        $timezone = (string) config('app.timezone', 'America/Lima');
        $canViewCosts = $actor->can('viewInternalCosts', Invoice::class);
        $isBranchScoped = $this->branchContext->isBranchScoped();

        if ($paymentStatus !== '') {
            // Filter strictly by derived payment_status from payment_allocations + invoice_returns (CA-08A-02).
            $allMatches = $query->limit(300)->get();
            $summaries = $this->balanceService->summarizeInvoices($allMatches);
            $filtered = $allMatches->filter(
                static fn (Invoice $inv): bool => $summaries[$inv->id]['payment_status']->value === $paymentStatus,
            )->values();

            $perPage = 20;
            $page = max(1, (int) $request->query('page', 1));
            $slice = $filtered->slice(($page - 1) * $perPage, $perPage)->values();

            $paginator = new LengthAwarePaginator(
                items: $slice,
                total: $filtered->count(),
                perPage: $perPage,
                currentPage: $page,
                options: [
                    'path' => $request->url(),
                    'query' => $request->query(),
                ],
            );
        } else {
            $paginator = $query->paginate(20)->withQueryString();
            $summaries = $this->balanceService->summarizeInvoices($paginator->items());
        }

        $paginator->through(
            static function (Invoice $invoice) use ($timezone, $canViewCosts, $summaries): array {
                $derived = $summaries[$invoice->id];

                $row = [
                    'id' => $invoice->id,
                    'branch_id' => $invoice->branch_id,
                    'branch_code' => $invoice->branch->code,
                    'branch_name' => $invoice->branch->name,
                    'origin' => $invoice->origin->value,
                    'full_number' => $invoice->full_number,
                    'series' => $invoice->series,
                    'document_type' => $invoice->document_type->value,
                    'status' => $invoice->status->value,
                    'payment_status' => $derived['payment_status']->value,
                    'electronic_status' => $invoice->electronic_status->value,
                    'payment_condition' => $invoice->payment_condition->value,
                    'payment_term_name' => $invoice->paymentTerm?->name,
                    'due_date' => $invoice->due_date?->format('d-m-Y'),
                    'credit_badge' => $invoice->due_date !== null ? 'CRÉDITO AL: '.$invoice->due_date->format('d-m-Y') : null,
                    'is_overdue' => $derived['is_overdue'],
                    'days_overdue' => $derived['days_overdue'],
                    'client_id' => $invoice->client_id,
                    'client_document_type' => $invoice->client_document_type->value,
                    'client_document_number' => $invoice->client_document_number,
                    'client_name' => $invoice->client_name,
                    'currency_symbol' => $invoice->currency_code->symbol(),
                    'total' => $invoice->total,
                    'paid_amount' => $derived['paid_amount'],
                    'returned_total' => $derived['returned_total'],
                    'balance_due' => $derived['balance_due'],
                    'service_order_id' => $invoice->service_order_id,
                    'service_order_code' => $invoice->serviceOrder?->order_code,
                    'vehicle_plate' => $invoice->serviceOrder?->vehicle->plate,
                    'issuer_name' => $invoice->issuer->name,
                    'issued_at' => $invoice->issued_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                    'pdf_a4_url' => route('invoices.pdf', ['invoice' => $invoice->id, 'format' => 'a4']),
                    'pdf_80mm_url' => route('invoices.pdf', ['invoice' => $invoice->id, 'format' => '80mm']),
                    'items_preview' => $invoice->items->map(static fn (InvoiceItem $item): array => [
                        'id' => $item->id,
                        'code' => $item->code,
                        'description' => $item->description,
                        'quantity' => $item->quantity,
                        'sunat_unit_code' => $item->sunat_unit_code->value,
                        'unit_price' => $item->unit_price,
                        'line_total' => $item->line_total,
                    ])->values()->all(),
                    'payments_preview' => $invoice->allocations->map(static fn (PaymentAllocation $alloc): array => [
                        'id' => $alloc->id,
                        'payment_code' => $alloc->payment->payment_code,
                        'payment_method' => $alloc->payment->payment_method->value,
                        'payment_status' => $alloc->payment->status->value,
                        'reference_number' => $alloc->payment->reference_number ?? '',
                        'amount' => $alloc->amount,
                        'allocated_at' => $alloc->allocated_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                    ])->values()->all(),
                    'returns_count' => $invoice->returns->count(),
                ];

                if ($canViewCosts) {
                    $row['internal_cost_total'] = $invoice->internal_cost_total;
                }

                return $row;
            },
        );

        return Inertia::render('invoices/index', [
            'invoices' => $paginator,
            'canViewCosts' => $canViewCosts,
            'canRecordPayment' => $actor->can('payments.create') && $isBranchScoped,
            'banks' => Bank::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'short_name', 'currency_code'])
                ->map(static fn (Bank $b): array => [
                    'id' => $b->id,
                    'code' => $b->code,
                    'short_name' => $b->short_name,
                    'currency_code' => $b->currency_code->value,
                ])->values()->all(),
            'yapeAccounts' => YapeAccount::query()->where('is_active', true)->orderBy('provider')->orderBy('alias')
                ->get(['id', 'provider', 'alias', 'phone_number'])
                ->map(static fn (YapeAccount $a): array => [
                    'id' => $a->id,
                    'provider' => $a->provider->value,
                    'alias' => $a->alias,
                    'phone_number' => $a->phone_number,
                ])->values()->all(),
            'filters' => [
                'origin' => $origin,
                'document_type' => $documentType,
                'status' => $status,
                'payment_status' => $paymentStatus,
                'payment_condition' => $paymentCondition,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'search' => $search,
            ],
        ]);
    }

    public function show(Request $request, Invoice $invoice): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('view', $invoice)) {
            abort(403, 'No tienes permisos para consultar comprobantes de otra sucursal.');
        }

        $invoice->load([
            'branch:id,code,name,address,phone',
            'paymentTerm:id,name,days',
            'issuer:id,name',
            'electronicDocument' => static function ($q): void {
                $q->withoutBranchScope()->with('attemptLogs');
            },
            'relatedInvoice' => static function ($q): void {
                $q->withoutBranchScope()->select(['id', 'branch_id', 'document_type', 'full_number']);
            },
            'childNotes' => static function ($q): void {
                $q->withoutBranchScope()->select(['id', 'branch_id', 'related_invoice_id', 'document_type', 'full_number', 'total', 'electronic_status', 'sunat_note_reason_code', 'issued_at']);
            },
            'voidRequests' => static function ($q): void {
                $q->withoutBranchScope()->with('requester:id,name');
            },
            'serviceOrder' => static function ($q): void {
                $q->withoutBranchScope()->with('vehicle:id,plate,vin,brand,model,color');
            },
            'items' => static function ($q): void {
                $q->withoutBranchScope()
                    ->with([
                        'employee' => static function ($empQuery): void {
                            $empQuery->withoutBranchScope()->select(['id', 'branch_id', 'full_name']);
                        },
                    ])
                    ->orderBy('sort_order')
                    ->orderBy('id');
            },
            'allocations' => static function ($q): void {
                $q->withoutBranchScope()
                    ->with([
                        'payment' => static function ($pq): void {
                            $pq->withoutBranchScope()->with(['bank:id,code,short_name', 'yapeAccount:id,provider,alias,phone_number']);
                        },
                    ])
                    ->orderBy('allocated_at')
                    ->orderBy('id');
            },
            'returns' => static function ($q): void {
                $q->withoutBranchScope()
                    ->with([
                        'returner:id,name',
                        'refundPayment' => static function ($pq): void {
                            $pq->withoutBranchScope()->select(['id', 'branch_id', 'payment_code', 'payment_method', 'amount_pen']);
                        },
                        'items' => static function ($iq): void {
                            $iq->withoutBranchScope();
                        },
                    ])
                    ->orderByDesc('returned_at');
            },
        ]);

        $timezone = (string) config('app.timezone', 'America/Lima');
        $canViewCosts = $actor->can('viewInternalCosts', Invoice::class);
        $isBranchScoped = $this->branchContext->isBranchScoped();
        $derived = $this->balanceService->summarizeInvoice($invoice);

        // Compute already returned quantity per invoice item for return modal
        $itemIds = $invoice->items->pluck('id')->all();
        $returnedQtyRows = $itemIds !== []
            ? InvoiceReturnItem::query()
                ->withoutBranchScope()
                ->whereIn('invoice_item_id', $itemIds)
                ->select(['invoice_item_id', DB::raw('SUM(quantity) as returned_qty')])
                ->groupBy('invoice_item_id')
                ->get()
            : collect();

        $returnedQtyMap = [];
        foreach ($returnedQtyRows as $row) {
            $rawQty = $row->getAttribute('returned_qty');
            $returnedQtyMap[(int) $row->invoice_item_id] = $this->calculator->roundUnit(is_scalar($rawQty) ? (string) $rawQty : '0');
        }

        $invoiceData = [
            'id' => $invoice->id,
            'branch_id' => $invoice->branch_id,
            'branch_code' => $invoice->branch->code,
            'branch_name' => $invoice->branch->name,
            'origin' => $invoice->origin->value,
            'full_number' => $invoice->full_number,
            'series' => $invoice->series,
            'correlative' => $invoice->correlative,
            'document_type' => $invoice->document_type->value,
            'status' => $invoice->status->value,
            'payment_status' => $derived['payment_status']->value,
            'electronic_status' => $invoice->electronic_status->value,
            'payment_condition' => $invoice->payment_condition->value,
            'payment_term_name' => $invoice->paymentTerm?->name,
            'due_date' => $invoice->due_date?->format('d-m-Y'),
            'credit_badge' => $invoice->due_date !== null ? 'CRÉDITO AL: '.$invoice->due_date->format('d-m-Y') : null,
            'is_overdue' => $derived['is_overdue'],
            'days_overdue' => $derived['days_overdue'],
            'tax_regime_snapshot' => $invoice->tax_regime_snapshot->value,
            'discriminates_igv' => $invoice->tax_regime_snapshot->discriminatesIgv(),
            'currency_code' => $invoice->currency_code->value,
            'currency_symbol' => $invoice->currency_code->symbol(),
            'tax_rate_percent' => $invoice->tax_rate_percent,
            'client_id' => $invoice->client_id,
            'client_document_type' => $invoice->client_document_type->value,
            'client_document_number' => $invoice->client_document_number,
            'client_name' => $invoice->client_name,
            'client_address' => $invoice->client_address ?? '',
            'taxable_amount' => $invoice->taxable_amount,
            'exempt_amount' => $invoice->exempt_amount,
            'unaffected_amount' => $invoice->unaffected_amount,
            'discount_total' => $invoice->discount_total,
            'subtotal' => $invoice->subtotal,
            'tax_amount' => $invoice->tax_amount,
            'total' => $invoice->total,
            'paid_amount' => $derived['paid_amount'],
            'returned_total' => $derived['returned_total'],
            'credit_applied_total' => $derived['credit_applied_total'],
            'refunded_total' => $derived['refunded_total'],
            'balance_due' => $derived['balance_due'],
            'issuer_name' => $invoice->issuer->name,
            'issued_at' => $invoice->issued_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
            'cancelled_at' => $invoice->cancelled_at?->copy()->timezone($timezone)->format('d/m/Y H:i'),
            'cancellation_reason' => $invoice->cancellation_reason,
            'notes' => $invoice->notes ?? '',
            'service_order' => $invoice->serviceOrder !== null ? [
                'id' => $invoice->serviceOrder->id,
                'order_code' => $invoice->serviceOrder->order_code,
                'vehicle_plate' => $invoice->serviceOrder->vehicle->plate,
                'vehicle_label' => trim($invoice->serviceOrder->vehicle->brand.' '.$invoice->serviceOrder->vehicle->model),
            ] : null,
            'items' => $invoice->items->map(function (InvoiceItem $item) use ($canViewCosts, $returnedQtyMap): array {
                $returnedQty = $returnedQtyMap[$item->id] ?? '0.0000';
                $returnableQty = $this->calculator->subtract($item->quantity, $returnedQty, DecimalCalculator::SCALE_UNIT);
                if ($this->calculator->isNegative($returnableQty)) {
                    $returnableQty = '0.0000';
                }

                $row = [
                    'id' => $item->id,
                    'item_type' => $item->item_type->value,
                    'code' => $item->code,
                    'description' => $item->description,
                    'sunat_unit_code' => $item->sunat_unit_code->value,
                    'tax_affectation' => $item->tax_affectation->value,
                    'quantity' => $item->quantity,
                    'returned_quantity' => $returnedQty,
                    'returnable_quantity' => $returnableQty,
                    'unit_price' => $item->unit_price,
                    'unit_base' => $item->unit_base,
                    'discount_percent' => $item->discount_percent,
                    'discount_amount' => $item->discount_amount,
                    'line_subtotal' => $item->line_subtotal,
                    'line_tax' => $item->line_tax,
                    'line_total' => $item->line_total,
                    'is_warranty_covered' => $item->is_warranty_covered,
                    'employee_name' => $item->employee?->full_name,
                ];

                if ($canViewCosts) {
                    $row['cost_price_snapshot'] = $item->cost_price_snapshot;
                    $row['internal_cost'] = $item->internal_cost;
                }

                return $row;
            })->values()->all(),
            'allocations' => $invoice->allocations->map(static fn (PaymentAllocation $alloc): array => [
                'id' => $alloc->id,
                'payment_id' => $alloc->payment_id,
                'payment_code' => $alloc->payment->payment_code,
                'payment_method' => $alloc->payment->payment_method->value,
                'payment_status' => $alloc->payment->status->value,
                'reference_number' => $alloc->payment->reference_number ?? '',
                'account_label' => $alloc->payment->bank !== null
                    ? $alloc->payment->bank->short_name
                    : ($alloc->payment->yapeAccount !== null ? $alloc->payment->yapeAccount->alias : ''),
                'amount' => $alloc->amount,
                'allocated_at' => $alloc->allocated_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'notes' => $alloc->notes ?? '',
            ])->values()->all(),
            'returns' => $invoice->returns->map(static fn (InvoiceReturn $ret): array => [
                'id' => $ret->id,
                'return_code' => $ret->return_code,
                'total_amount' => $ret->total_amount,
                'credit_applied_amount' => $ret->credit_applied_amount,
                'refund_amount' => $ret->refund_amount,
                'refund_payment_code' => $ret->refundPayment?->payment_code,
                'reason' => $ret->reason,
                'returner_name' => $ret->returner->name,
                'returned_at' => $ret->returned_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'items_count' => $ret->items->count(),
            ])->values()->all(),
            'pdf_a4_url' => route('invoices.pdf', ['invoice' => $invoice->id, 'format' => 'a4']),
            'pdf_80mm_url' => route('invoices.pdf', ['invoice' => $invoice->id, 'format' => '80mm']),
            'related_invoice' => $invoice->relatedInvoice instanceof Invoice ? [
                'id' => $invoice->relatedInvoice->id,
                'full_number' => $invoice->relatedInvoice->full_number,
                'document_type' => $invoice->relatedInvoice->document_type->value,
                'reason_code' => $invoice->sunat_note_reason_code,
                'reason_description' => $invoice->sunat_note_reason_description,
            ] : null,
            'electronic_document' => $invoice->electronicDocument instanceof ElectronicDocument ? [
                'provider' => $invoice->electronicDocument->provider->value,
                'environment' => $invoice->electronicDocument->environment->value,
                'dispatch_mode' => $invoice->electronicDocument->dispatch_mode->value,
                'status' => $invoice->electronicDocument->status->value,
                'attempts' => $invoice->electronicDocument->attempts,
                'sunat_ticket' => $invoice->electronicDocument->sunat_ticket,
                'sunat_response_code' => $invoice->electronicDocument->sunat_response_code,
                'sunat_response_description' => $invoice->electronicDocument->sunat_response_description,
                'digest_hash' => $invoice->electronicDocument->digest_hash,
                'has_xml' => $invoice->electronicDocument->xml_path !== null,
                'has_cdr' => $invoice->electronicDocument->cdr_path !== null,
                'xml_url' => $invoice->electronicDocument->xml_path !== null ? route('invoices.electronic.xml', $invoice) : null,
                'cdr_url' => $invoice->electronicDocument->cdr_path !== null ? route('invoices.electronic.cdr', $invoice) : null,
                'accepted_at' => $invoice->electronicDocument->accepted_at?->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'rejected_at' => $invoice->electronicDocument->rejected_at?->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'voided_at' => $invoice->electronicDocument->voided_at?->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'next_retry_at' => $invoice->electronicDocument->next_retry_at?->copy()->timezone($timezone)->format('d/m/Y H:i'),
            ] : null,
            'child_notes' => $invoice->childNotes->map(static fn (Invoice $note): array => [
                'id' => $note->id,
                'document_type' => $note->document_type->value,
                'full_number' => $note->full_number,
                'total' => $note->total,
                'electronic_status' => $note->electronic_status->value,
                'reason_code' => $note->sunat_note_reason_code,
                'issued_at' => $note->issued_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
            ])->values()->all(),
            'void_requests' => $invoice->voidRequests->map(static fn (ElectronicVoidRequest $vr): array => [
                'id' => $vr->id,
                'void_type' => $vr->void_type->value,
                'batch_code' => $vr->batch_code,
                'reason' => $vr->reason,
                'status' => $vr->status,
                'sunat_ticket' => $vr->sunat_ticket,
                'sunat_response_description' => $vr->sunat_response_description,
                'requester_name' => $vr->requester->name,
                'requested_at' => $vr->requested_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
            ])->values()->all(),
        ];

        if ($canViewCosts) {
            $invoiceData['internal_cost_total'] = $invoice->internal_cost_total;
        }

        $canCreateReturn = $isBranchScoped
            && $invoice->document_type === DocumentSeriesType::InternalSaleNote
            && $invoice->status === InvoiceStatus::Issued
            && $actor->can('returns.create')
            && $this->branchContext->branchId() === $invoice->branch_id;

        $canRecordPayment = $isBranchScoped
            && $invoice->status === InvoiceStatus::Issued
            && $invoice->document_type !== DocumentSeriesType::Quote
            && ! $invoice->document_type->isCreditNote()
            && $this->calculator->isPositive($derived['balance_due'])
            && $actor->can('payments.create')
            && $this->branchContext->branchId() === $invoice->branch_id;

        $sameBranch = $isBranchScoped && $this->branchContext->branchId() === $invoice->branch_id;
        $canResendElectronic = $sameBranch
            && $invoice->document_type->isElectronicSunat()
            && in_array($invoice->electronic_status, [InvoiceElectronicStatus::Pending, InvoiceElectronicStatus::Rejected], true)
            && $actor->can('electronic_invoicing.resend');

        $canEmitElectronicNotes = $sameBranch
            && in_array($invoice->document_type, [DocumentSeriesType::Factura, DocumentSeriesType::Boleta], true)
            && $invoice->status === InvoiceStatus::Issued
            && $invoice->electronic_status === InvoiceElectronicStatus::Accepted
            && $actor->can('electronic_invoicing.emit_notes');

        $canVoidElectronic = $sameBranch
            && $invoice->document_type->isElectronicSunat()
            && $invoice->status === InvoiceStatus::Issued
            && $invoice->electronic_status === InvoiceElectronicStatus::Accepted
            && $actor->can('electronic_invoicing.void');

        $shareLinks = PdfShareLink::query()
            ->withoutBranchScope()
            ->where('branch_id', $invoice->branch_id)
            ->where('target_type', 'invoice')
            ->where('target_id', $invoice->id)
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (PdfShareLink $link): array => [
                'id' => $link->id,
                'uuid' => $link->uuid,
                'format' => $link->format,
                'signed_url' => $this->pdfShareLinkService->buildSignedUrl($link),
                'expires_at' => $link->expires_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'is_accessible' => $link->isAccessible(),
                'is_revoked' => $link->revoked_at !== null,
                'download_count' => $link->download_count,
            ])
            ->values()
            ->all();

        $activeSignedUrl = collect($shareLinks)->firstWhere('is_accessible', true)['signed_url'] ?? '';
        $whatsappLink = $invoice->client !== null
            ? $this->whatsappLinkBuilder->buildForClient(
                client: $invoice->client,
                templateKey: 'payment_receipt',
                placeholders: [
                    '{orden}' => $invoice->serviceOrder !== null ? $invoice->serviceOrder->order_code : $invoice->full_number,
                    '{placa}' => $invoice->serviceOrder !== null ? ($invoice->serviceOrder->vehicle->plate ?? '—') : '—',
                    '{total}' => 'S/ '.$invoice->total.($activeSignedUrl !== '' ? " — Comprobante PDF: {$activeSignedUrl}" : ''),
                ],
                requiresMarketingConsent: false,
            )
            : [
                'allowed' => false,
                'reason' => 'Comprobante emitido a cliente genérico sin número de WhatsApp.',
                'phone' => null,
                'message' => '',
                'url' => null,
            ];

        return Inertia::render('invoices/show', [
            'invoice' => $invoiceData,
            'canViewCosts' => $canViewCosts,
            'canRecordPayment' => $canRecordPayment,
            'canCreateReturn' => $canCreateReturn,
            'canResendElectronic' => $canResendElectronic,
            'canEmitElectronicNotes' => $canEmitElectronicNotes,
            'canVoidElectronic' => $canVoidElectronic,
            'canManagePdfLinks' => $sameBranch && $actor->can('pdf_links.manage'),
            'pdfShareLinks' => $shareLinks,
            'whatsappLink' => $whatsappLink,
            'banks' => Bank::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'short_name', 'currency_code'])
                ->map(static fn (Bank $b): array => [
                    'id' => $b->id,
                    'code' => $b->code,
                    'short_name' => $b->short_name,
                    'currency_code' => $b->currency_code->value,
                ])->values()->all(),
            'yapeAccounts' => YapeAccount::query()->where('is_active', true)->orderBy('provider')->orderBy('alias')
                ->get(['id', 'provider', 'alias', 'phone_number'])
                ->map(static fn (YapeAccount $a): array => [
                    'id' => $a->id,
                    'provider' => $a->provider->value,
                    'alias' => $a->alias,
                    'phone_number' => $a->phone_number,
                ])->values()->all(),
        ]);
    }

    public function pdf(Request $request, Invoice $invoice): HttpResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('view', $invoice)) {
            abort(403, 'No tienes permisos para descargar comprobantes de otra sucursal.');
        }

        $format = $request->query('format') === '80mm' ? '80mm' : 'a4';
        $pdf = $format === '80mm'
            ? $this->pdfService->build80mm($invoice)
            : $this->pdfService->buildA4($invoice);

        $filename = sprintf('comprobante-%s-%s.pdf', $invoice->full_number, $format);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
