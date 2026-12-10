<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pos;

use App\Enums\InvoiceStatus;
use App\Enums\ServiceOrderItemType;
use App\Enums\ServiceOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\StorePosSaleRequest;
use App\Models\Bank;
use App\Models\CashRegister;
use App\Models\Client;
use App\Models\MaintenanceKit;
use App\Models\MaintenanceKitItem;
use App\Models\PaymentTerm;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\YapeAccount;
use App\Services\Cash\CashRegisterService;
use App\Services\CompanySettingsService;
use App\Services\Pos\PosService;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PosController extends Controller
{
    public function __construct(
        private readonly PosService $posService,
        private readonly CompanySettingsService $companySettingsService,
        private readonly CashRegisterService $cashRegisterService,
        private readonly BranchContext $branchContext,
        private readonly DecimalCalculator $calculator,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('pos.use')) {
            abort(403, 'No tienes permisos para acceder al Punto de Venta (POS).');
        }

        $branchId = $this->branchContext->defaultBranchId();
        $isBranchScoped = $this->branchContext->isResolved();
        $canRecordImmediatePayment = false;
        $timezone = (string) config('app.timezone', 'America/Lima');

        $pendingReceptionsQuery = ServiceOrder::query()
            ->with(['branch:id,code,name', 'client:id,full_name,document_number', 'vehicle:id,plate,brand,model'])
            ->whereNotNull('sent_to_sales_at')
            ->whereNotIn('status', [
                ServiceOrderStatus::Cancelled->value,
                ServiceOrderStatus::Rejected->value,
                ServiceOrderStatus::Delivered->value,
            ])
            ->whereDoesntHave('invoices', static function ($q): void {
                $q->withoutBranchScope()->where('status', '!=', InvoiceStatus::Cancelled->value);
            })
            ->orderByDesc('sent_to_sales_at')
            ->limit(30);

        $pendingReceptions = $pendingReceptionsQuery->get()->map(static fn (ServiceOrder $order): array => [
            'id' => $order->id,
            'order_code' => $order->order_code,
            'branch_id' => $order->branch_id,
            'branch_code' => $order->branch->code,
            'branch_name' => $order->branch->name,
            'client_id' => $order->client_id,
            'client_name' => $order->client->full_name,
            'vehicle_plate' => $order->vehicle->plate ?: 'Sin placa',
            'vehicle_label' => trim($order->vehicle->brand.' '.$order->vehicle->model),
            'reported_issue' => $order->reported_issue,
            'received_at' => $order->received_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
        ])->values()->all();

        $maintenanceKits = MaintenanceKit::query()
            ->where('is_active', true)
            ->with(['items' => static function ($q): void {
                $q->where('item_type', ServiceOrderItemType::PartStock->value)
                    ->whereNotNull('product_id')
                    ->with('product:id,sku,barcode,name,sunat_unit_code,tax_affectation,is_fractional,base_sale_price,preferential_sale_price,vip_sale_price,is_active');
            }])
            ->orderBy('name')
            ->get()
            ->map(function (MaintenanceKit $kit): array {
                $kitItems = $kit->items
                    ->filter(static fn (MaintenanceKitItem $item): bool => $item->product !== null && $item->product->is_active)
                    ->map(function (MaintenanceKitItem $item): array {
                        $prod = $item->product;

                        return [
                            'product_id' => (int) $item->product_id,
                            'sku' => $prod !== null ? $prod->sku : '',
                            'name' => $prod !== null ? $prod->name : '',
                            'quantity' => $this->calculator->roundUnit($item->quantity),
                            'base_sale_price' => $this->calculator->roundUnit($prod !== null ? $prod->base_sale_price : '0'),
                            'preferential_sale_price' => $this->calculator->roundUnit($prod !== null ? $prod->preferential_sale_price : '0'),
                            'vip_sale_price' => $this->calculator->roundUnit($prod !== null ? $prod->vip_sale_price : '0'),
                            'sunat_unit_code' => $prod !== null ? $prod->sunat_unit_code->value : 'NIU',
                            'is_fractional' => $prod !== null && $prod->is_fractional,
                        ];
                    })
                    ->values()
                    ->all();

                return [
                    'id' => $kit->id,
                    'code' => $kit->code,
                    'name' => $kit->name,
                    'items' => $kitItems,
                ];
            })
            ->filter(static fn (array $kit): bool => $kit['items'] !== [])
            ->values()
            ->all();

        $initialProducts = $branchId !== null
            ? $this->posService->lookupProductsForBranch($branchId, '', 25)
            : [];

        $clients = Client::query()
            ->where('is_active', true)
            ->where('is_anonymized', false)
            ->orderBy('full_name')
            ->limit(150)
            ->get(['id', 'document_type', 'document_number', 'full_name', 'phone_whatsapp'])
            ->map(static fn (Client $client): array => [
                'id' => $client->id,
                'document_type' => $client->document_type->value,
                'document_number' => $client->document_number,
                'full_name' => $client->full_name,
                'phone_whatsapp' => $client->phone_whatsapp ?? '',
            ])
            ->values()
            ->all();

        $banks = Bank::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'short_name', 'account_number', 'currency_code'])
            ->map(static fn (Bank $bank): array => [
                'id' => $bank->id,
                'code' => $bank->code,
                'short_name' => $bank->short_name,
                'account_number' => $bank->account_number ?? '',
                'currency_code' => $bank->currency_code->value,
            ])
            ->values()
            ->all();

        $yapeAccounts = YapeAccount::query()
            ->where('is_active', true)
            ->orderBy('provider')
            ->orderBy('alias')
            ->get(['id', 'provider', 'alias', 'phone_number'])
            ->map(static fn (YapeAccount $acc): array => [
                'id' => $acc->id,
                'provider' => $acc->provider->value,
                'alias' => $acc->alias,
                'phone_number' => $acc->phone_number,
            ])
            ->values()
            ->all();

        $paymentTerms = PaymentTerm::query()
            ->where('is_active', true)
            ->orderBy('days')
            ->get(['id', 'code', 'name', 'days', 'is_default'])
            ->map(static fn (PaymentTerm $term): array => [
                'id' => $term->id,
                'code' => $term->code,
                'name' => $term->name,
                'days' => $term->days,
                'is_default' => $term->is_default,
            ])
            ->values()
            ->all();

        $company = $this->companySettingsService->getSetting();
        $lastIssued = $request->session()->get('pos_last_invoice');
        $openRegister = $branchId !== null
            ? $this->cashRegisterService->findOpenRegisterForBranch($branchId)
            : null;

        return Inertia::render('pos/index', [
            'initialProducts' => $initialProducts,
            'pendingReceptions' => $pendingReceptions,
            'maintenanceKits' => $maintenanceKits,
            'clients' => $clients,
            'banks' => $banks,
            'yapeAccounts' => $yapeAccounts,
            'paymentTerms' => $paymentTerms,
            'openCashRegister' => $openRegister instanceof CashRegister ? [
                'id' => $openRegister->id,
                'register_code' => $openRegister->register_code,
            ] : null,
            'canSubmit' => $isBranchScoped,
            'canRecordImmediatePayment' => $canRecordImmediatePayment,
            'maxDiscountPercent' => '0.00',
            'taxContext' => [
                'tax_regime' => $company->tax_regime->value,
                'discriminates_igv' => false,
                'default_igv_rate' => '0.00',
                'currency_symbol' => $company->currency_symbol,
            ],
            'lastIssued' => is_array($lastIssued) ? $lastIssued : null,
        ]);
    }

    public function lookup(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('pos.use')) {
            abort(403, 'No tienes permisos para buscar productos en el POS.');
        }

        $requestedBranchId = is_numeric($request->query('branch_id')) ? (int) $request->query('branch_id') : null;
        $branchId = $requestedBranchId ?? $this->branchContext->defaultBranchId();
        if ($branchId === null) {
            return response()->json(['data' => []]);
        }

        $search = is_string($request->query('q')) ? $request->query('q') : '';

        return response()->json([
            'data' => $this->posService->lookupProductsForBranch($branchId, $search, 20),
        ]);
    }

    public function store(StorePosSaleRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $explicitBranchId = $this->branchContext->isGlobal() && $request->filled('branch_id')
            ? $request->integer('branch_id')
            : null;

        $invoice = $this->posService->createSaleOrQuote($actor, $request->validated(), $explicitBranchId);

        return redirect()
            ->route('pos.index')
            ->with('success', "Boleta {$invoice->full_number} generada en estado Pendiente de pago por {$invoice->currency_code->symbol()} {$invoice->total} y enviada a Caja.")
            ->with('pos_last_invoice', [
                'id' => $invoice->id,
                'full_number' => $invoice->full_number,
                'document_type' => $invoice->document_type->value,
                'total' => $invoice->total,
                'show_url' => route('invoices.show', $invoice),
                'pdf_a4_url' => route('invoices.pdf', ['invoice' => $invoice->id, 'format' => 'a4']),
                'pdf_80mm_url' => route('invoices.pdf', ['invoice' => $invoice->id, 'format' => '80mm']),
            ]);
    }
}
