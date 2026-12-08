<?php

declare(strict_types=1);

namespace App\Http\Controllers\Workshop;

use App\Enums\ServiceOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\StoreClientRequest;
use App\Http\Requests\Workshop\StoreServiceOrderRequest;
use App\Http\Requests\Workshop\StoreVehicleRequest;
use App\Http\Requests\Workshop\TransitionServiceOrderRequest;
use App\Http\Requests\Workshop\UpdateServiceOrderInspectionRequest;
use App\Http\Requests\Workshop\UpdateServiceOrderRequest;
use App\Models\Client;
use App\Models\Employee;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderInspection;
use App\Models\ServiceOrderInspectionPhoto;
use App\Models\ServiceOrderStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\ClientService;
use App\Services\VehicleService;
use App\Services\Workshop\ServiceOrderPdfService;
use App\Services\Workshop\ServiceOrderService;
use App\Services\Workshop\ServiceOrderStateMachine;
use App\Support\Branch\BranchContext;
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
        $isBranchScoped = $this->branchContext->isBranchScoped();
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

        $isBranchScoped = $this->branchContext->isBranchScoped();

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
        ]);

        $timezone = (string) config('app.timezone', 'America/Lima');
        $isBranchScoped = $this->branchContext->isBranchScoped();
        $isTerminal = $serviceOrder->status->isTerminal();
        $canUpdate = ! $isTerminal && $isBranchScoped && $actor->can('update', $serviceOrder);
        $canTransition = ! $isTerminal && $isBranchScoped && $actor->can('transition', $serviceOrder);
        $canCancel = ! $isTerminal && $isBranchScoped && $actor->can('cancel', $serviceOrder);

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
            ],
            'allowedTransitions' => $canTransition
                ? $this->stateMachine->availableTransitionValues($serviceOrder->status, $canCancel)
                : [],
            'mechanics' => $mechanics,
            'canUpdate' => $canUpdate,
            'canTransition' => $canTransition,
            'canCancel' => $canCancel,
            'receiptPdfUrl' => route('service-orders.receipt-pdf', $serviceOrder),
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
