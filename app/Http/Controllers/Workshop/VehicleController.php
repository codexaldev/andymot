<?php

declare(strict_types=1);

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Http\Requests\Workshop\StoreVehicleRequest;
use App\Http\Requests\Workshop\TransferVehicleOwnerRequest;
use App\Http\Requests\Workshop\UpdateVehicleRequest;
use App\Models\Client;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleOwner;
use App\Services\VehicleService;
use App\Services\Workshop\ServiceOrderService;
use App\Support\Branch\BranchContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class VehicleController extends Controller
{
    public function __construct(
        private readonly VehicleService $vehicleService,
        private readonly ServiceOrderService $serviceOrderService,
        private readonly BranchContext $branchContext,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', Vehicle::class)) {
            abort(403, 'No tienes permisos para consultar mototaxis.');
        }

        $filters = [
            'fuel_type' => $request->query('fuel_type'),
            'without_plate' => $request->query('without_plate'),
            'search' => $request->query('search'),
        ];

        $paginator = $this->vehicleService->paginate($filters)->through(static fn (Vehicle $vehicle): array => [
            'id' => $vehicle->id,
            'plate' => $vehicle->plate,
            'vin' => $vehicle->vin,
            'engine_number' => $vehicle->engine_number,
            'municipal_code' => $vehicle->municipal_code,
            'brand' => $vehicle->brand,
            'model' => $vehicle->model,
            'year' => $vehicle->year,
            'color' => $vehicle->color,
            'engine_displacement_cc' => $vehicle->engine_displacement_cc,
            'fuel_type' => $vehicle->fuel_type->value,
            'current_odometer_km' => $vehicle->current_odometer_km,
            'current_owner_id' => $vehicle->current_owner_id,
            'current_owner_name' => $vehicle->currentOwner?->full_name,
            'current_owner_document' => $vehicle->currentOwner?->document_number,
            'notes' => $vehicle->notes ?? '',
            'is_active' => $vehicle->is_active,
        ]);

        $clients = Client::query()
            ->where('is_active', true)
            ->where('is_anonymized', false)
            ->orderBy('full_name')
            ->get(['id', 'document_type', 'document_number', 'full_name'])
            ->map(static fn (Client $client): array => [
                'id' => $client->id,
                'document_type' => $client->document_type->value,
                'document_number' => $client->document_number,
                'full_name' => $client->full_name,
            ])
            ->values()
            ->all();

        return Inertia::render('vehicles/index', [
            'vehicles' => $paginator,
            'clients' => $clients,
            'canCreate' => $actor->can('create', Vehicle::class) && $this->branchContext->isResolved(),
            'canUpdate' => $actor->can('vehicles.update') && $this->branchContext->isResolved(),
            'filters' => [
                'fuel_type' => is_string($filters['fuel_type']) ? $filters['fuel_type'] : '',
                'without_plate' => $filters['without_plate'] === '1',
                'search' => is_string($filters['search']) ? $filters['search'] : '',
            ],
        ]);
    }

    public function show(Request $request, Vehicle $vehicle): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('view', $vehicle)) {
            abort(403, 'No tienes permisos para consultar esta mototaxi.');
        }

        $vehicle->load(['currentOwner', 'ownershipHistory.client']);
        $timezone = (string) config('app.timezone', 'America/Lima');

        $eligibleClients = Client::query()
            ->where('is_active', true)
            ->where('is_anonymized', false)
            ->orderBy('full_name')
            ->get(['id', 'document_type', 'document_number', 'full_name'])
            ->map(static fn (Client $client): array => [
                'id' => $client->id,
                'document_type' => $client->document_type->value,
                'document_number' => $client->document_number,
                'full_name' => $client->full_name,
            ])
            ->values()
            ->all();

        return Inertia::render('vehicles/show', [
            'vehicle' => [
                'id' => $vehicle->id,
                'plate' => $vehicle->plate,
                'vin' => $vehicle->vin,
                'engine_number' => $vehicle->engine_number,
                'municipal_code' => $vehicle->municipal_code,
                'brand' => $vehicle->brand,
                'model' => $vehicle->model,
                'year' => $vehicle->year,
                'color' => $vehicle->color,
                'engine_displacement_cc' => $vehicle->engine_displacement_cc,
                'fuel_type' => $vehicle->fuel_type->value,
                'current_odometer_km' => $vehicle->current_odometer_km,
                'current_owner_id' => $vehicle->current_owner_id,
                'current_owner_name' => $vehicle->currentOwner?->full_name,
                'current_owner_document' => $vehicle->currentOwner?->document_number,
                'current_owner_whatsapp' => $vehicle->currentOwner?->phone_whatsapp,
                'notes' => $vehicle->notes ?? '',
                'is_active' => $vehicle->is_active,
            ],
            'ownershipHistory' => $vehicle->ownershipHistory->map(static fn (VehicleOwner $item): array => [
                'id' => $item->id,
                'client_id' => $item->client_id,
                'client_name' => $item->client->full_name,
                'client_document' => $item->client->document_number,
                'client_anonymized' => $item->client->is_anonymized,
                'started_at' => $item->started_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'ended_at' => $item->ended_at?->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'is_current' => $item->is_current,
                'notes' => $item->notes ?? '',
            ])->values()->all(),
            'eligibleClients' => $eligibleClients,
            'canTransferOwner' => $actor->can('transferOwner', $vehicle) && $this->branchContext->isResolved(),
            'canCreateServiceOrder' => $actor->can('create', ServiceOrder::class) && $this->branchContext->isResolved(),
            'technicalHistory' => $this->serviceOrderService->technicalHistoryForVehicle(
                vehicle: $vehicle,
                actor: $actor,
                activeBranchId: $this->branchContext->branchId(),
                isGlobalView: $this->branchContext->isGlobal(),
            ),
        ]);
    }

    public function store(StoreVehicleRequest $request): RedirectResponse
    {
        $this->vehicleService->create($request->validated());

        return redirect()
            ->route('vehicles.index')
            ->with('success', 'Mototaxi Bajaj registrada correctamente.');
    }

    public function update(UpdateVehicleRequest $request, Vehicle $vehicle): RedirectResponse
    {
        $this->vehicleService->update($vehicle, $request->validated());

        return redirect()
            ->route('vehicles.index')
            ->with('success', 'Datos de la mototaxi actualizados.');
    }

    public function transferOwner(TransferVehicleOwnerRequest $request, Vehicle $vehicle): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $this->vehicleService->transferOwner(
            $actor,
            $vehicle,
            $request->integer('new_owner_id'),
            $request->string('notes')->toString(),
        );

        return redirect()
            ->route('vehicles.show', $vehicle)
            ->with('success', 'Propietario actualizado atómicamente en el historial.');
    }
}
