<?php

declare(strict_types=1);

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\User;
use App\Services\Billing\InvoicePdfService;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

final class InvoiceController extends Controller
{
    public function __construct(
        private readonly InvoicePdfService $pdfService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', Invoice::class)) {
            abort(403, 'No tienes permisos para consultar comprobantes.');
        }

        $documentType = is_string($request->query('document_type')) ? trim($request->query('document_type')) : '';
        $status = is_string($request->query('status')) ? trim($request->query('status')) : '';
        $paymentStatus = is_string($request->query('payment_status')) ? trim($request->query('payment_status')) : '';
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';

        $query = Invoice::query()
            ->with([
                'branch:id,code,name',
                'serviceOrder' => static function ($q): void {
                    $q->withoutBranchScope()->select(['id', 'branch_id', 'order_code', 'vehicle_id'])->with('vehicle:id,plate,brand,model');
                },
                'issuer:id,name',
            ])
            ->orderByDesc('issued_at')
            ->orderByDesc('id');

        if ($documentType !== '') {
            $query->where('document_type', $documentType);
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($paymentStatus !== '') {
            $query->where('payment_status', $paymentStatus);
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

        $paginator = $query->paginate(20)->withQueryString()->through(
            static function (Invoice $invoice) use ($timezone, $canViewCosts): array {
                $row = [
                    'id' => $invoice->id,
                    'branch_id' => $invoice->branch_id,
                    'branch_code' => $invoice->branch->code,
                    'branch_name' => $invoice->branch->name,
                    'full_number' => $invoice->full_number,
                    'document_type' => $invoice->document_type->value,
                    'status' => $invoice->status->value,
                    'payment_status' => $invoice->payment_status->value,
                    'electronic_status' => $invoice->electronic_status->value,
                    'client_document_type' => $invoice->client_document_type->value,
                    'client_document_number' => $invoice->client_document_number,
                    'client_name' => $invoice->client_name,
                    'currency_symbol' => $invoice->currency_code->symbol(),
                    'total' => $invoice->total,
                    'paid_amount' => $invoice->paid_amount,
                    'balance_due' => $invoice->balance_due,
                    'service_order_id' => $invoice->service_order_id,
                    'service_order_code' => $invoice->serviceOrder?->order_code,
                    'vehicle_plate' => $invoice->serviceOrder?->vehicle->plate,
                    'issuer_name' => $invoice->issuer->name,
                    'issued_at' => $invoice->issued_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                    'pdf_a4_url' => route('invoices.pdf', ['invoice' => $invoice->id, 'format' => 'a4']),
                    'pdf_80mm_url' => route('invoices.pdf', ['invoice' => $invoice->id, 'format' => '80mm']),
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
            'filters' => [
                'document_type' => $documentType,
                'status' => $status,
                'payment_status' => $paymentStatus,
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
            'issuer:id,name',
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
        ]);

        $timezone = (string) config('app.timezone', 'America/Lima');
        $canViewCosts = $actor->can('viewInternalCosts', Invoice::class);

        $invoiceData = [
            'id' => $invoice->id,
            'branch_id' => $invoice->branch_id,
            'branch_code' => $invoice->branch->code,
            'branch_name' => $invoice->branch->name,
            'full_number' => $invoice->full_number,
            'series' => $invoice->series,
            'correlative' => $invoice->correlative,
            'document_type' => $invoice->document_type->value,
            'status' => $invoice->status->value,
            'payment_status' => $invoice->payment_status->value,
            'electronic_status' => $invoice->electronic_status->value,
            'tax_regime_snapshot' => $invoice->tax_regime_snapshot->value,
            'discriminates_igv' => $invoice->tax_regime_snapshot->discriminatesIgv(),
            'currency_code' => $invoice->currency_code->value,
            'currency_symbol' => $invoice->currency_code->symbol(),
            'tax_rate_percent' => $invoice->tax_rate_percent,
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
            'paid_amount' => $invoice->paid_amount,
            'balance_due' => $invoice->balance_due,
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
            'items' => $invoice->items->map(static function (InvoiceItem $item) use ($canViewCosts): array {
                $row = [
                    'id' => $item->id,
                    'item_type' => $item->item_type->value,
                    'code' => $item->code,
                    'description' => $item->description,
                    'sunat_unit_code' => $item->sunat_unit_code->value,
                    'tax_affectation' => $item->tax_affectation->value,
                    'quantity' => $item->quantity,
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
            'pdf_a4_url' => route('invoices.pdf', ['invoice' => $invoice->id, 'format' => 'a4']),
            'pdf_80mm_url' => route('invoices.pdf', ['invoice' => $invoice->id, 'format' => '80mm']),
        ];

        if ($canViewCosts) {
            $invoiceData['internal_cost_total'] = $invoice->internal_cost_total;
        }

        return Inertia::render('invoices/show', [
            'invoice' => $invoiceData,
            'canViewCosts' => $canViewCosts,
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
