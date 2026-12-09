<?php

declare(strict_types=1);

namespace App\Http\Controllers\Workshop;

use App\Enums\ServiceOrderItemApprovalStatus;
use App\Enums\ServiceOrderItemType;
use App\Enums\ServiceOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\StoreClientRequest;
use App\Http\Requests\Workshop\StoreServiceOrderRequest;
use App\Http\Requests\Workshop\StoreVehicleRequest;
use App\Http\Requests\Workshop\TransitionServiceOrderRequest;
use App\Http\Requests\Workshop\UpdateServiceOrderInspectionRequest;
use App\Http\Requests\Workshop\UpdateServiceOrderRequest;
use App\Models\Bank;
use App\Models\BranchStock;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\MaintenanceKit;
use App\Models\Payment;
use App\Models\PaymentTerm;
use App\Models\PdfShareLink;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderInspection;
use App\Models\ServiceOrderInspectionPhoto;
use App\Models\ServiceOrderItem;
use App\Models\ServiceOrderStatusLog;
use App\Models\TaxRate;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\YapeAccount;
use App\Services\Billing\InvoiceBalanceService;
use App\Services\Billing\PdfShareLinkService;
use App\Services\CatalogPriceResolver;
use App\Services\ClientService;
use App\Services\CompanySettingsService;
use App\Services\Notifications\WhatsappLinkBuilder;
use App\Services\VehicleService;
use App\Services\Workshop\MaintenanceKitService;
use App\Services\Workshop\ServiceOrderPdfService;
use App\Services\Workshop\ServiceOrderService;
use App\Services\Workshop\ServiceOrderStateMachine;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

final class ServiceOrderController extends Controller
{
    public function __construct(
        private readonly ServiceOrderService $serviceOrderService,
        private readonly ServiceOrderStateMachine $stateMachine,
        private readonly ServiceOrderPdfService $pdfService,
        private readonly MaintenanceKitService $maintenanceKitService,
        private readonly InvoiceBalanceService $invoiceBalanceService,
        private readonly PdfShareLinkService $pdfShareLinkService,
        private readonly WhatsappLinkBuilder $whatsappLinkBuilder,
        private readonly CatalogPriceResolver $priceResolver,
        private readonly CompanySettingsService $companySettingsService,
        private readonly DecimalCalculator $calculator,
        private readonly ClientService $clientService,
        private readonly VehicleService $vehicleService,
        private readonly BranchContext $branchContext,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', ServiceOrder::class)) {
            abort(403, 'No tienes permisos para consultar el control de patio.');
        }

        $filters = [
            'status' => is_string($request->query('status')) ? $request->query('status') : 'active',
            'service_type' => $request->query('service_type'),
            'lead_employee_id' => $request->query('lead_employee_id'),
            'contingency_only' => $request->query('contingency_only'),
            'search' => $request->query('search'),
        ];

        $timezone = (string) config('app.timezone', 'America/Lima');
        $isBranchScoped = $this->branchContext->isResolved();
        $canTransitionBase = $actor->can('service_orders.transition') && $isBranchScoped;

        $paginator = $this->serviceOrderService->paginatePatio($filters)->through(
            static fn (ServiceOrder $order): array => [
                'id' => $order->id,
                'branch_id' => $order->branch_id,
                'branch_code' => $order->branch->code,
                'branch_name' => $order->branch->name,
                'order_code' => $order->order_code,
                'status' => $order->status->value,
                'service_type' => $order->service_type->value,
                'payer_type' => $order->payer_type->value,
                'mileage' => $order->mileage,
                'fuel_level' => $order->fuel_level->value,
                'gas_level' => $order->gas_level?->value,
                'reported_issue' => $order->reported_issue,
                'lock_version' => $order->lock_version,
                'is_contingency' => $order->is_contingency,
                'manual_ticket_number' => $order->manual_ticket_number,
                'received_at' => $order->received_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'recorded_at' => $order->recorded_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'estimated_delivery_at' => $order->estimated_delivery_at?->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'client_name' => $order->client->full_name,
                'client_document' => $order->client->document_number,
                'client_whatsapp' => $order->client->phone_whatsapp,
                'driver_name' => $order->driver_name,
                'vehicle_id' => $order->vehicle_id,
                'vehicle_plate' => $order->vehicle->plate,
                'vehicle_vin' => $order->vehicle->vin,
                'vehicle_engine_number' => $order->vehicle->engine_number,
                'vehicle_label' => trim($order->vehicle->brand.' '.$order->vehicle->model),
                'vehicle_color' => $order->vehicle->color,
                'lead_employee_id' => $order->lead_employee_id,
                'lead_employee_name' => $order->leadEmployee?->full_name,
                'photos_count' => (int) ($order->photos_count ?? 0),
                'can_convert_to_received' => $canTransitionBase && $order->status === ServiceOrderStatus::Quote,
            ],
        );

        $mechanics = Employee::query()
            ->where('is_active', true)
            ->orderBy('full_name')
            ->get(['id', 'full_name', 'specialty'])
            ->map(static fn (Employee $emp): array => [
                'id' => $emp->id,
                'full_name' => $emp->full_name,
                'specialty' => $emp->specialty->value,
            ])
            ->values()
            ->all();

        return Inertia::render('service-orders/index', [
            'orders' => $paginator,
            'statusCounts' => $this->serviceOrderService->patioStatusCounts(),
            'mechanics' => $mechanics,
            'canCreate' => $actor->can('create', ServiceOrder::class) && $isBranchScoped,
            'canTransition' => $canTransitionBase,
            'filters' => [
                'status' => $filters['status'],
                'service_type' => is_string($filters['service_type']) ? $filters['service_type'] : '',
                'lead_employee_id' => is_string($filters['lead_employee_id']) ? $filters['lead_employee_id'] : '',
                'contingency_only' => $filters['contingency_only'] === '1',
                'search' => is_string($filters['search']) ? $filters['search'] : '',
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('create', ServiceOrder::class)) {
            abort(403, 'No tienes permisos para registrar órdenes de servicio.');
        }

        $mechanics = Employee::query()
            ->where('is_active', true)
            ->orderBy('full_name')
            ->get(['id', 'full_name', 'specialty'])
            ->map(static fn (Employee $emp): array => [
                'id' => $emp->id,
                'full_name' => $emp->full_name,
                'specialty' => $emp->specialty->value,
            ])
            ->values()
            ->all();

        $clients = Client::query()
            ->where('is_active', true)
            ->where('is_anonymized', false)
            ->orderBy('full_name')
            ->limit(100)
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

        $preselectedVehicle = null;
        $vehicleIdParam = $request->query('vehicle_id');
        if (is_numeric($vehicleIdParam)) {
            $vehicle = Vehicle::query()
                ->with('currentOwner:id,document_type,document_number,full_name,phone_whatsapp')
                ->where('is_active', true)
                ->find((int) $vehicleIdParam);

            if ($vehicle instanceof Vehicle) {
                $preselectedVehicle = $this->formatVehicleLookupItem($vehicle);
            }
        }

        $recentVehicles = Vehicle::query()
            ->with('currentOwner:id,document_type,document_number,full_name,phone_whatsapp')
            ->where('is_active', true)
            ->orderByDesc('id')
            ->limit(12)
            ->get()
            ->map(fn (Vehicle $vehicle): array => $this->formatVehicleLookupItem($vehicle))
            ->values()
            ->all();

        $isBranchScoped = $this->branchContext->isResolved();

        return Inertia::render('service-orders/create', [
            'mechanics' => $mechanics,
            'clients' => $clients,
            'recentVehicles' => $recentVehicles,
            'preselectedVehicle' => $preselectedVehicle,
            'canSubmit' => $isBranchScoped,
            'canCreateClient' => $actor->can('create', Client::class) && $isBranchScoped,
            'canCreateVehicle' => $actor->can('create', Vehicle::class) && $isBranchScoped,
            'photoLimits' => [
                'max_count' => (int) config('codexal.inspection_photos.max_count', 4),
                'max_kb' => (int) config('codexal.inspection_photos.max_kb', 300),
            ],
        ]);
    }

    public function lookupVehicles(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', ServiceOrder::class) && ! $actor->can('viewAny', Vehicle::class)) {
            abort(403, 'No tienes permisos para buscar mototaxis.');
        }

        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';

        $query = Vehicle::query()
            ->with('currentOwner:id,document_type,document_number,full_name,phone_whatsapp')
            ->where('is_active', true)
            ->orderByDesc('id')
            ->limit(15);

        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(static function ($q) use ($term): void {
                $q->where('plate', 'like', $term)
                    ->orWhere('vin', 'like', $term)
                    ->orWhere('engine_number', 'like', $term)
                    ->orWhere('municipal_code', 'like', $term)
                    ->orWhere('model', 'like', $term)
                    ->orWhereHas('currentOwner', static function ($ownerQuery) use ($term): void {
                        $ownerQuery->where('full_name', 'like', $term)
                            ->orWhere('document_number', 'like', $term);
                    });
            });
        }

        $items = $query->get()
            ->map(fn (Vehicle $vehicle): array => $this->formatVehicleLookupItem($vehicle))
            ->values()
            ->all();

        return response()->json(['data' => $items]);
    }

    public function quickStoreClient(StoreClientRequest $request): JsonResponse
    {
        $client = $this->clientService->create($request->validated());

        return response()->json([
            'client' => [
                'id' => $client->id,
                'document_type' => $client->document_type->value,
                'document_number' => $client->document_number,
                'full_name' => $client->full_name,
                'phone_whatsapp' => $client->phone_whatsapp ?? '',
            ],
        ], 201);
    }

    public function quickStoreVehicle(StoreVehicleRequest $request): JsonResponse
    {
        $vehicle = $this->vehicleService->create($request->validated());
        $vehicle->load('currentOwner:id,document_type,document_number,full_name,phone_whatsapp');

        return response()->json([
            'vehicle' => $this->formatVehicleLookupItem($vehicle),
        ], 201);
    }

    public function store(StoreServiceOrderRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $rawPhotos = $request->file('photos', []);
        /** @var list<UploadedFile> $photoFiles */
        $photoFiles = [];
        if ($rawPhotos instanceof UploadedFile) {
            $photoFiles = [$rawPhotos];
        } elseif (is_array($rawPhotos)) {
            foreach ($rawPhotos as $file) {
                $photoFiles[] = $file;
            }
        }

        $rawCaptions = $request->input('photo_captions', []);
        /** @var array<int, string|null> $photoCaptions */
        $photoCaptions = is_array($rawCaptions) ? $rawCaptions : [];

        $order = $this->serviceOrderService->create(
            actor: $actor,
            data: $request->validated(),
            photoFiles: $photoFiles,
            photoCaptions: $photoCaptions,
        );

        return redirect()
            ->route('service-orders.show', $order)
            ->with('success', "Orden {$order->order_code} registrada correctamente. Ya puedes imprimir el Ticket 80 mm.");
    }

    public function show(Request $request, ServiceOrder $serviceOrder): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('view', $serviceOrder)) {
            abort(403, 'No tienes permisos para acceder a órdenes de otra sucursal.');
        }

        $serviceOrder->load([
            'branch:id,code,name,address,phone',
            'client:id,document_type,document_number,full_name,phone_whatsapp,is_anonymized',
            'vehicle:id,plate,vin,engine_number,municipal_code,brand,model,year,color,fuel_type,current_odometer_km',
            'leadEmployee' => static function ($query): void {
                $query->withoutBranchScope()->select(['id', 'branch_id', 'full_name', 'specialty']);
            },
            'creator:id,name',
            'inspection' => static function ($query): void {
                $query->withoutBranchScope()->with('inspector:id,name');
            },
            'photos' => static function ($query): void {
                $query->withoutBranchScope()->orderBy('sort_order')->orderBy('id');
            },
            'statusLogs' => static function ($query): void {
                $query->withoutBranchScope()->with('changedBy:id,name')->orderByDesc('changed_at')->orderByDesc('id');
            },
            'items' => static function ($query): void {
                $query->withoutBranchScope()
                    ->with([
                        'product:id,sku,name,sunat_unit_code,is_fractional',
                        'service:id,code,name',
                        'employee' => static function ($empQuery): void {
                            $empQuery->withoutBranchScope()->select(['id', 'branch_id', 'full_name', 'specialty']);
                        },
                        'stockReservation' => static function ($resQuery): void {
                            $resQuery->withoutBranchScope()->select(['id', 'branch_id', 'status', 'quantity']);
                        },
                        'maintenanceKit:id,code,name',
                    ])
                    ->orderBy('sort_order')
                    ->orderBy('id');
            },
            'activeInvoice' => static function ($query): void {
                $query->withoutBranchScope();
            },
            'advancePayments' => static function ($query): void {
                $query->withoutBranchScope()
                    ->with(['bank:id,code,short_name', 'yapeAccount:id,provider,alias,phone_number'])
                    ->orderBy('paid_at')
                    ->orderBy('id');
            },
        ]);

        $timezone = (string) config('app.timezone', 'America/Lima');
        $isBranchScoped = $this->branchContext->isResolved();
        $isTerminal = $serviceOrder->status->isTerminal();
        $activeInvoice = $serviceOrder->activeInvoice;
        $hasActiveInvoice = $activeInvoice instanceof Invoice;
        $canUpdate = ! $isTerminal && ! $hasActiveInvoice && $isBranchScoped && $actor->can('update', $serviceOrder);
        $canTransition = ! $isTerminal && $isBranchScoped && $actor->can('transition', $serviceOrder);
        $canCancel = ! $isTerminal && ! $hasActiveInvoice && $isBranchScoped && $actor->can('cancel', $serviceOrder);
        $canSettle = $isBranchScoped
            && ! $hasActiveInvoice
            && in_array($serviceOrder->status, [ServiceOrderStatus::InProgress, ServiceOrderStatus::Ready], true)
            && $actor->can('settle', $serviceOrder);
        $canViewCosts = $actor->can('costs.view');

        $mechanics = Employee::query()
            ->withoutBranchScope()
            ->where('branch_id', $serviceOrder->branch_id)
            ->where('is_active', true)
            ->orderBy('full_name')
            ->get(['id', 'full_name', 'specialty'])
            ->map(static fn (Employee $emp): array => [
                'id' => $emp->id,
                'full_name' => $emp->full_name,
                'specialty' => $emp->specialty->value,
            ])
            ->values()
            ->all();

        $approvedClientParts = [];
        $pendingClientParts = [];
        $warrantyCoveredParts = [];
        $internalCostParts = [];
        $hasPendingApproval = false;
        $approvedCount = 0;
        $approvedBillableCount = 0;

        $formattedItems = $serviceOrder->items->map(function (ServiceOrderItem $item) use (
            $canViewCosts,
            &$approvedClientParts,
            &$pendingClientParts,
            &$warrantyCoveredParts,
            &$internalCostParts,
            &$hasPendingApproval,
            &$approvedCount,
            &$approvedBillableCount,
        ): array {
            if ($item->approval_status === ServiceOrderItemApprovalStatus::PendingApproval) {
                $hasPendingApproval = true;
                $pendingClientParts[] = $item->client_amount;
            } elseif ($item->approval_status === ServiceOrderItemApprovalStatus::Approved) {
                $approvedCount++;
                $approvedClientParts[] = $item->client_amount;
                $internalCostParts[] = $this->calculator->roundTotal($item->internal_cost);

                if ($item->item_type !== ServiceOrderItemType::ClientSupplied) {
                    $approvedBillableCount++;
                }

                if ($item->is_warranty_covered) {
                    $warrantyCoveredParts[] = $item->line_total;
                }
            }

            $row = [
                'id' => $item->id,
                'item_type' => $item->item_type->value,
                'approval_status' => $item->approval_status->value,
                'product_id' => $item->product_id,
                'product_sku' => $item->product?->sku,
                'service_id' => $item->service_id,
                'service_code' => $item->service?->code,
                'employee_id' => $item->employee_id,
                'employee_name' => $item->employee?->full_name,
                'maintenance_kit_code' => $item->maintenanceKit?->code,
                'stock_reservation_id' => $item->stock_reservation_id,
                'reservation_status' => $item->stockReservation?->status->value,
                'description' => $item->description,
                'sunat_unit_code' => $item->sunat_unit_code->value,
                'tax_affectation' => $item->tax_affectation->value,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'discount_percent' => $item->discount_percent,
                'discount_amount' => $item->discount_amount,
                'line_total' => $item->line_total,
                'client_amount' => $item->client_amount,
                'is_warranty_covered' => $item->is_warranty_covered,
                'notes' => $item->notes ?? '',
            ];

            if ($canViewCosts) {
                $row['cost_price_snapshot'] = $item->cost_price_snapshot;
                $row['internal_cost'] = $item->internal_cost;
            }

            return $row;
        })->values()->all();

        $itemsSummary = [
            'approved_client_total' => $this->calculator->sum($approvedClientParts, DecimalCalculator::SCALE_TOTAL),
            'pending_client_total' => $this->calculator->sum($pendingClientParts, DecimalCalculator::SCALE_TOTAL),
            'warranty_covered_total' => $this->calculator->sum($warrantyCoveredParts, DecimalCalculator::SCALE_TOTAL),
            'has_pending_approval' => $hasPendingApproval,
            'approved_count' => $approvedCount,
            'approved_billable_count' => $approvedBillableCount,
        ];

        if ($canViewCosts) {
            $itemsSummary['internal_cost_total'] = $this->calculator->sum($internalCostParts, DecimalCalculator::SCALE_TOTAL);
        }

        $branchStocks = BranchStock::query()
            ->withoutBranchScope()
            ->where('branch_id', $serviceOrder->branch_id)
            ->get(['product_id', 'physical_stock', 'available_stock'])
            ->keyBy('product_id');

        $catalogProducts = Product::query()
            ->where('is_active', true)
            ->with('branchPrices')
            ->orderBy('name')
            ->get()
            ->map(function (Product $product) use ($serviceOrder, $branchStocks): array {
                $stock = $branchStocks->get($product->id);

                return [
                    'id' => $product->id,
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'sunat_unit_code' => $product->sunat_unit_code->value,
                    'tax_affectation' => $product->tax_affectation->value,
                    'is_fractional' => $product->is_fractional,
                    'effective_price' => $this->priceResolver->resolveProductPrice($product, $serviceOrder->branch_id)['effective_price'],
                    'available_stock' => $stock instanceof BranchStock ? $stock->available_stock : '0.0000',
                    'physical_stock' => $stock instanceof BranchStock ? $stock->physical_stock : '0.0000',
                ];
            })
            ->values()
            ->all();

        $catalogServices = Service::query()
            ->where('is_active', true)
            ->with('branchPrices')
            ->orderBy('name')
            ->get()
            ->map(fn (Service $service): array => [
                'id' => $service->id,
                'code' => $service->code,
                'name' => $service->name,
                'tax_affectation' => $service->tax_affectation->value,
                'effective_price' => $this->priceResolver->resolveServicePrice($service, $serviceOrder->branch_id)['effective_price'],
                'estimated_minutes' => $service->estimated_minutes,
            ])
            ->values()
            ->all();

        $maintenanceKits = $this->maintenanceKitService->list(['active_only' => true])
            ->map(fn (MaintenanceKit $kit): array => $this->maintenanceKitService->formatKit($kit, $serviceOrder->branch_id))
            ->values()
            ->all();

        $company = $this->companySettingsService->getSetting();
        $defaultRate = TaxRate::query()->where('is_default', true)->where('is_active', true)->first();
        $defaultIgvRate = $defaultRate instanceof TaxRate ? $this->calculator->roundTotal($defaultRate->rate) : '18.00';

        $formattedActiveInvoice = null;
        if ($activeInvoice instanceof Invoice) {
            $activeInvoiceBalance = $this->invoiceBalanceService->summarizeInvoice($activeInvoice);
            $formattedActiveInvoice = [
                'id' => $activeInvoice->id,
                'full_number' => $activeInvoice->full_number,
                'document_type' => $activeInvoice->document_type->value,
                'status' => $activeInvoice->status->value,
                'payment_status' => $activeInvoiceBalance['payment_status']->value,
                'electronic_status' => $activeInvoice->electronic_status->value,
                'payment_condition' => $activeInvoice->payment_condition->value,
                'due_date' => $activeInvoice->due_date?->format('d-m-Y'),
                'credit_badge' => $activeInvoice->due_date !== null ? 'CRÉDITO AL: '.$activeInvoice->due_date->format('d-m-Y') : null,
                'currency_symbol' => $activeInvoice->currency_code->symbol(),
                'total' => $activeInvoice->total,
                'paid_amount' => $activeInvoiceBalance['paid_amount'],
                'balance_due' => $activeInvoiceBalance['balance_due'],
                'issued_at' => $activeInvoice->issued_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'show_url' => route('invoices.show', $activeInvoice),
                'pdf_a4_url' => route('invoices.pdf', ['invoice' => $activeInvoice->id, 'format' => 'a4']),
                'pdf_80mm_url' => route('invoices.pdf', ['invoice' => $activeInvoice->id, 'format' => '80mm']),
            ];
        }

        $advancePaymentSummaries = $this->invoiceBalanceService->summarizePayments($serviceOrder->advancePayments);
        $formattedAdvances = $serviceOrder->advancePayments->map(static function (Payment $pay) use ($timezone, $advancePaymentSummaries): array {
            $summary = $advancePaymentSummaries[$pay->id] ?? ['allocated_amount' => '0.00', 'unallocated_amount' => '0.00'];

            return [
                'id' => $pay->id,
                'payment_code' => $pay->payment_code,
                'payment_method' => $pay->payment_method->value,
                'status' => $pay->status->value,
                'amount_pen' => $pay->amount_pen,
                'allocated_amount' => $summary['allocated_amount'],
                'unallocated_amount' => $summary['unallocated_amount'],
                'reference_number' => $pay->reference_number ?? '',
                'paid_at' => $pay->paid_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
            ];
        })->values()->all();

        $activeAdvancesTotal = $this->calculator->sum(
            $serviceOrder->advancePayments
                ->where('status.value', 'active')
                ->pluck('amount_pen')
                ->map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '0.00')
                ->all(),
            DecimalCalculator::SCALE_TOTAL,
        );

        $paymentTerms = PaymentTerm::query()->where('is_active', true)->orderBy('days')
            ->get(['id', 'code', 'name', 'days', 'is_default'])
            ->map(static fn (PaymentTerm $t): array => [
                'id' => $t->id,
                'code' => $t->code,
                'name' => $t->name,
                'days' => $t->days,
                'is_default' => $t->is_default,
            ])->values()->all();

        $banks = Bank::query()->where('is_active', true)->orderBy('name')
            ->get(['id', 'code', 'short_name', 'currency_code'])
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

        $canRecordAdvance = ! $isTerminal
            && ! $hasActiveInvoice
            && $isBranchScoped
            && $actor->can('payments.create');

        $inspection = $serviceOrder->inspection;

        return Inertia::render('service-orders/show', [
            'order' => [
                'id' => $serviceOrder->id,
                'branch_id' => $serviceOrder->branch_id,
                'branch_code' => $serviceOrder->branch->code,
                'branch_name' => $serviceOrder->branch->name,
                'order_code' => $serviceOrder->order_code,
                'status' => $serviceOrder->status->value,
                'is_terminal' => $isTerminal,
                'lock_version' => $serviceOrder->lock_version,
                'service_type' => $serviceOrder->service_type->value,
                'payer_type' => $serviceOrder->payer_type->value,
                'mileage' => $serviceOrder->mileage,
                'fuel_level' => $serviceOrder->fuel_level->value,
                'gas_level' => $serviceOrder->gas_level?->value,
                'driver_name' => $serviceOrder->driver_name ?? '',
                'driver_phone' => $serviceOrder->driver_phone ?? '',
                'reported_issue' => $serviceOrder->reported_issue,
                'diagnosis_notes' => $serviceOrder->diagnosis_notes ?? '',
                'cancellation_reason' => $serviceOrder->cancellation_reason,
                'is_contingency' => $serviceOrder->is_contingency,
                'manual_ticket_number' => $serviceOrder->manual_ticket_number,
                'received_at' => $serviceOrder->received_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'recorded_at' => $serviceOrder->recorded_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'estimated_delivery_at' => $serviceOrder->estimated_delivery_at?->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'estimated_delivery_input' => $serviceOrder->estimated_delivery_at?->copy()->timezone($timezone)->format('Y-m-d\TH:i') ?? '',
                'delivered_at' => $serviceOrder->delivered_at?->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'closed_at' => $serviceOrder->closed_at?->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'creator_name' => $serviceOrder->creator->name,
                'lead_employee_id' => $serviceOrder->lead_employee_id,
                'lead_employee_name' => $serviceOrder->leadEmployee?->full_name,
                'client' => [
                    'id' => $serviceOrder->client->id,
                    'document_type' => $serviceOrder->client->document_type->value,
                    'document_number' => $serviceOrder->client->document_number,
                    'full_name' => $serviceOrder->client->full_name,
                    'phone_whatsapp' => $serviceOrder->client->phone_whatsapp ?? '',
                ],
                'vehicle' => [
                    'id' => $serviceOrder->vehicle->id,
                    'plate' => $serviceOrder->vehicle->plate,
                    'vin' => $serviceOrder->vehicle->vin,
                    'engine_number' => $serviceOrder->vehicle->engine_number,
                    'municipal_code' => $serviceOrder->vehicle->municipal_code,
                    'brand' => $serviceOrder->vehicle->brand,
                    'model' => $serviceOrder->vehicle->model,
                    'year' => $serviceOrder->vehicle->year,
                    'color' => $serviceOrder->vehicle->color,
                    'fuel_type' => $serviceOrder->vehicle->fuel_type->value,
                    'current_odometer_km' => $serviceOrder->vehicle->current_odometer_km,
                ],
                'inspection' => $inspection instanceof ServiceOrderInspection ? [
                    'checklist' => $inspection->checklistValues(),
                    'exterior_condition_tags' => $inspection->exterior_condition_tags ?? [],
                    'exterior_notes' => $inspection->exterior_notes ?? '',
                    'valuables_notes' => $inspection->valuables_notes ?? '',
                    'inspector_name' => $inspection->inspector->name,
                    'inspected_at' => $inspection->inspected_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                ] : null,
                'photos' => $serviceOrder->photos->map(static fn (ServiceOrderInspectionPhoto $photo): array => [
                    'id' => $photo->id,
                    'url' => route('service-orders.photos.show', ['serviceOrder' => $serviceOrder->id, 'photo' => $photo->id]),
                    'caption' => $photo->caption ?? '',
                    'size_bytes' => $photo->size_bytes,
                    'width' => $photo->width,
                    'height' => $photo->height,
                    'sort_order' => $photo->sort_order,
                ])->values()->all(),
                'status_logs' => $serviceOrder->statusLogs->map(static fn (ServiceOrderStatusLog $log): array => [
                    'id' => $log->id,
                    'from_status' => $log->from_status?->value,
                    'to_status' => $log->to_status->value,
                    'reason' => $log->reason ?? '',
                    'changed_by_name' => $log->changedBy->name,
                    'changed_at' => $log->changed_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                ])->values()->all(),
                'items' => $formattedItems,
                'items_summary' => $itemsSummary,
                'active_invoice' => $formattedActiveInvoice,
                'advance_payments' => $formattedAdvances,
                'active_advances_total' => $activeAdvancesTotal,
            ],
            'allowedTransitions' => $canTransition
                ? $this->stateMachine->availableTransitionValues($serviceOrder->status, $canCancel)
                : [],
            'mechanics' => $mechanics,
            'maintenanceKits' => $maintenanceKits,
            'catalogProducts' => $catalogProducts,
            'catalogServices' => $catalogServices,
            'paymentTerms' => $paymentTerms,
            'banks' => $banks,
            'yapeAccounts' => $yapeAccounts,
            'canUpdate' => $canUpdate,
            'canTransition' => $canTransition,
            'canCancel' => $canCancel,
            'canSettle' => $canSettle,
            'canRecordAdvance' => $canRecordAdvance,
            'canViewCosts' => $canViewCosts,
            'maxDiscountPercent' => $this->calculator->roundTotal($actor->maxDiscountPercent()),
            'taxContext' => [
                'tax_regime' => $company->tax_regime->value,
                'discriminates_igv' => $company->tax_regime->discriminatesIgv(),
                'default_igv_rate' => $defaultIgvRate,
                'currency_symbol' => $company->currency_symbol,
            ],
            'receiptPdfUrl' => route('service-orders.receipt-pdf', $serviceOrder),
            'canManagePdfLinks' => ($this->branchContext->isGlobal() || $this->branchContext->branchId() === $serviceOrder->branch_id) && $actor->can('pdf_links.manage'),
            'pdfShareLinks' => PdfShareLink::query()
                ->withoutBranchScope()
                ->where('branch_id', $serviceOrder->branch_id)
                ->where('target_type', 'service_order')
                ->where('target_id', $serviceOrder->id)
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
                ->all(),
            'whatsappLink' => $this->whatsappLinkBuilder->buildForClient(
                client: $serviceOrder->client,
                templateKey: match ($serviceOrder->status) {
                    ServiceOrderStatus::Quote => 'quote_ready',
                    ServiceOrderStatus::Ready, ServiceOrderStatus::Delivered => 'order_ready',
                    default => 'order_received',
                },
                placeholders: [
                    '{orden}' => $serviceOrder->order_code,
                    '{placa}' => $serviceOrder->vehicle->plate ?: "{$serviceOrder->vehicle->brand} {$serviceOrder->vehicle->model}",
                    '{total}' => "{$company->currency_symbol} {$itemsSummary['approved_client_total']}",
                ],
                requiresMarketingConsent: false,
            ),
            'photoLimits' => [
                'max_count' => (int) config('codexal.inspection_photos.max_count', 4),
                'max_kb' => (int) config('codexal.inspection_photos.max_kb', 300),
            ],
        ]);
    }

    public function update(UpdateServiceOrderRequest $request, ServiceOrder $serviceOrder): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->serviceOrderService->update($actor, $serviceOrder, $request->validated());

        return redirect()
            ->route('service-orders.show', $updated)
            ->with('success', "Orden {$updated->order_code} actualizada (versión {$updated->lock_version}).");
    }

    public function updateInspection(UpdateServiceOrderInspectionRequest $request, ServiceOrder $serviceOrder): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->serviceOrderService->updateInspection($actor, $serviceOrder, $request->validated());

        return redirect()
            ->route('service-orders.show', $updated)
            ->with('success', "Inspección 3 ruedas actualizada en la orden {$updated->order_code}.");
    }

    public function transition(TransitionServiceOrderRequest $request, ServiceOrder $serviceOrder): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $toStatus = ServiceOrderStatus::from($request->string('to_status')->toString());
        $reason = $request->filled('reason') ? $request->string('reason')->toString() : null;

        $updated = $this->serviceOrderService->transitionStatus(
            actor: $actor,
            serviceOrder: $serviceOrder,
            toStatus: $toStatus,
            expectedLockVersion: $request->integer('lock_version'),
            reason: $reason,
        );

        return redirect()
            ->back()
            ->with('success', "Orden {$updated->order_code} actualizada al estado solicitado.");
    }

    public function receiptPdf(Request $request, ServiceOrder $serviceOrder): HttpResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('view', $serviceOrder)) {
            abort(403, 'No tienes permisos para descargar el ticket de una orden de otra sucursal.');
        }

        $pdf = $this->pdfService->buildReceptionTicket80mm($serviceOrder);
        $filename = 'ticket-'.$serviceOrder->order_code.'.pdf';

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @return array{
     *     id: int,
     *     plate: ?string,
     *     vin: ?string,
     *     engine_number: ?string,
     *     municipal_code: ?string,
     *     brand: string,
     *     model: string,
     *     color: ?string,
     *     fuel_type: string,
     *     current_odometer_km: int,
     *     current_owner_id: ?int,
     *     current_owner_name: ?string,
     *     current_owner_document: ?string,
     *     current_owner_whatsapp: ?string
     * }
     */
    private function formatVehicleLookupItem(Vehicle $vehicle): array
    {
        return [
            'id' => $vehicle->id,
            'plate' => $vehicle->plate,
            'vin' => $vehicle->vin,
            'engine_number' => $vehicle->engine_number,
            'municipal_code' => $vehicle->municipal_code,
            'brand' => $vehicle->brand,
            'model' => $vehicle->model,
            'color' => $vehicle->color,
            'fuel_type' => $vehicle->fuel_type->value,
            'current_odometer_km' => $vehicle->current_odometer_km,
            'current_owner_id' => $vehicle->current_owner_id,
            'current_owner_name' => $vehicle->currentOwner?->full_name,
            'current_owner_document' => $vehicle->currentOwner?->document_number,
            'current_owner_whatsapp' => $vehicle->currentOwner?->phone_whatsapp,
        ];
    }
}
