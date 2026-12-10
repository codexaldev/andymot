<?php

declare(strict_types=1);

namespace App\Services\Workshop;

use App\Enums\DocumentSeriesType;
use App\Enums\ExteriorConditionTag;
use App\Enums\FuelLevel;
use App\Enums\InspectionItemStatus;
use App\Enums\InvoiceElectronicStatus;
use App\Enums\InvoiceStatus;
use App\Enums\ServiceOrderItemApprovalStatus;
use App\Enums\ServiceOrderItemType;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Enums\ServiceOrderStatus;
use App\Exceptions\ServiceOrderConflictException;
use App\Exceptions\ServiceOrderException;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderInspection;
use App\Models\ServiceOrderStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AuditLogger;
use App\Services\DocumentNumberGenerator;
use App\Support\Branch\BranchContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Core application service for Bajaj 3-wheel workshop reception, contingency capture,
 * inspection checklist, optimistic locking, patio control, and cross-branch technical history.
 */
final readonly class ServiceOrderService
{
    public function __construct(
        private BranchContext $branchContext,
        private DocumentNumberGenerator $documentNumberGenerator,
        private ServiceOrderStateMachine $stateMachine,
        private ServiceOrderPhotoService $photoService,
        private ServiceOrderItemService $itemService,
        private ServiceReminderService $serviceReminderService,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, ServiceOrder>
     */
    public function paginatePatio(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = ServiceOrder::query()
            ->with([
                'branch:id,code,name',
                'client:id,document_type,document_number,full_name,phone_whatsapp',
                'vehicle:id,plate,vin,engine_number,brand,model,color,fuel_type,current_odometer_km',
                'leadEmployee' => static function ($employeeQuery): void {
                    $employeeQuery->withoutBranchScope()->select(['id', 'branch_id', 'full_name', 'specialty']);
                },
            ])
            ->withCount('photos')
            ->orderByDesc('received_at')
            ->orderByDesc('id');

        $tab = $filters['status'] ?? 'active';
        if (is_string($tab)) {
            if ($tab === 'active') {
                $query->whereIn('status', ServiceOrderStatus::activePatioValues());
            } elseif ($tab === 'closed') {
                $query->whereIn('status', ServiceOrderStatus::terminalValues());
            } elseif (in_array($tab, ServiceOrderStatus::values(), true)) {
                $query->where('status', $tab);
            }
        }

        $serviceType = $filters['service_type'] ?? null;
        if (is_string($serviceType) && in_array($serviceType, ServiceOrderServiceType::values(), true)) {
            $query->where('service_type', $serviceType);
        }

        $leadEmployeeId = $filters['lead_employee_id'] ?? null;
        if (is_numeric($leadEmployeeId) && (int) $leadEmployeeId > 0) {
            $query->where('lead_employee_id', (int) $leadEmployeeId);
        }

        if (($filters['contingency_only'] ?? null) === '1') {
            $query->where('is_contingency', true);
        }

        $search = $filters['search'] ?? null;
        if (is_string($search) && trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(static function ($searchQuery) use ($term): void {
                $searchQuery->where('order_code', 'like', $term)
                    ->orWhere('manual_ticket_number', 'like', $term)
                    ->orWhere('driver_name', 'like', $term)
                    ->orWhere('reported_issue', 'like', $term)
                    ->orWhereHas('vehicle', static function ($vehicleQuery) use ($term): void {
                        $vehicleQuery->where('plate', 'like', $term)
                            ->orWhere('vin', 'like', $term)
                            ->orWhere('engine_number', 'like', $term)
                            ->orWhere('municipal_code', 'like', $term);
                    })
                    ->orWhereHas('client', static function ($clientQuery) use ($term): void {
                        $clientQuery->where('full_name', 'like', $term)
                            ->orWhere('document_number', 'like', $term);
                    });
            });
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Returns live status counts for the patio control tabs in the active branch context.
     *
     * @return array<string, int>
     */
    public function patioStatusCounts(): array
    {
        /** @var array<string, int|string> $rawCounts */
        $rawCounts = ServiceOrder::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $counts = [
            'all' => 0,
            'active' => 0,
            'closed' => 0,
        ];

        foreach (ServiceOrderStatus::cases() as $status) {
            $count = isset($rawCounts[$status->value]) ? (int) $rawCounts[$status->value] : 0;
            $counts[$status->value] = $count;
            $counts['all'] += $count;

            if (in_array($status->value, ServiceOrderStatus::activePatioValues(), true)) {
                $counts['active'] += $count;
            }

            if ($status->isTerminal()) {
                $counts['closed'] += $count;
            }
        }

        return $counts;
    }

    /**
     * Creates a new workshop service order (or quote), its Bajaj 3-wheel inspection checklist,
     * initial immutable status log, and validated private photos inside one atomic transaction.
     *
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $photoFiles
     * @param  array<int, string|null>  $photoCaptions
     */
    public function create(
        User $actor,
        array $data,
        array $photoFiles = [],
        array $photoCaptions = [],
    ): ServiceOrder {
        $branchId = $this->branchContext->requireBranchId();

        $clientId = (int) $data['client_id'];
        $vehicleId = (int) $data['vehicle_id'];
        $leadEmployeeId = isset($data['lead_employee_id']) && is_numeric($data['lead_employee_id']) && (int) $data['lead_employee_id'] > 0
            ? (int) $data['lead_employee_id']
            : null;

        $initialStatusValue = is_string($data['initial_status'] ?? null) ? $data['initial_status'] : ServiceOrderStatus::Received->value;
        $initialStatus = in_array($initialStatusValue, [ServiceOrderStatus::Quote->value, ServiceOrderStatus::Received->value], true)
            ? ServiceOrderStatus::from($initialStatusValue)
            : ServiceOrderStatus::Received;

        $recordedAt = now();
        $timezone = (string) config('app.timezone', 'America/Lima');
        $manualTicketNumber = $this->nullableUpperTrim($data['manual_ticket_number'] ?? null);
        $contingencyFlag = (bool) ($data['is_contingency'] ?? false);

        if (isset($data['received_at']) && is_string($data['received_at']) && trim($data['received_at']) !== '') {
            $receivedAt = Carbon::parse($data['received_at'], $timezone)->timezone(config('app.timezone', 'America/Lima'));
        } else {
            $receivedAt = $recordedAt->copy();
        }

        if ($receivedAt->gt($recordedAt->copy()->addMinutes(2))) {
            throw ValidationException::withMessages([
                'received_at' => 'La fecha de recepción no puede ser futura respecto a la hora del servidor.',
            ]);
        }

        $isContingency = $contingencyFlag
            || $manualTicketNumber !== null
            || abs($receivedAt->diffInSeconds($recordedAt)) >= 60;

        if ($contingencyFlag && $manualTicketNumber === null) {
            throw ValidationException::withMessages([
                'manual_ticket_number' => 'En modo contingencia debes ingresar el número de boleta o ticket manual.',
            ]);
        }

        $estimatedDeliveryAt = isset($data['estimated_delivery_at']) && is_string($data['estimated_delivery_at']) && trim($data['estimated_delivery_at']) !== ''
            ? Carbon::parse($data['estimated_delivery_at'], $timezone)
            : null;

        return DB::transaction(function () use (
            $actor,
            $branchId,
            $clientId,
            $vehicleId,
            $leadEmployeeId,
            $initialStatus,
            $data,
            $receivedAt,
            $recordedAt,
            $manualTicketNumber,
            $isContingency,
            $estimatedDeliveryAt,
            $photoFiles,
            $photoCaptions,
        ): ServiceOrder {
            $client = Client::query()->find($clientId);
            if (! $client instanceof Client || ! $client->is_active || $client->is_anonymized) {
                throw ValidationException::withMessages([
                    'client_id' => ServiceOrderException::inactiveClientOrVehicle('cliente')->getMessage(),
                ]);
            }

            $vehicle = Vehicle::query()->lockForUpdate()->find($vehicleId);
            if (! $vehicle instanceof Vehicle || ! $vehicle->is_active) {
                throw ValidationException::withMessages([
                    'vehicle_id' => ServiceOrderException::inactiveClientOrVehicle('vehículo')->getMessage(),
                ]);
            }

            if ($leadEmployeeId !== null) {
                $this->assertValidBranchMechanic($branchId, $leadEmployeeId);
            }

            $generated = $this->documentNumberGenerator->next(
                branchId: $branchId,
                documentType: DocumentSeriesType::ServiceOrder,
                actor: $actor,
                context: [
                    'vehicle_id' => $vehicle->id,
                    'client_id' => $client->id,
                    'initial_status' => $initialStatus->value,
                ],
            );

            $mileage = max(0, (int) $data['mileage']);
            $fuelLevel = FuelLevel::from((string) $data['fuel_level']);
            $gasLevel = isset($data['gas_level']) && is_string($data['gas_level']) && trim($data['gas_level']) !== ''
                ? FuelLevel::from($data['gas_level'])
                : null;

            $order = ServiceOrder::query()->create([
                'branch_id' => $branchId,
                'document_series_id' => $generated->documentSeriesId,
                'order_code' => $generated->formattedNumber,
                'client_id' => $client->id,
                'vehicle_id' => $vehicle->id,
                'lead_employee_id' => $leadEmployeeId,
                'created_by' => $actor->id,
                'driver_name' => $this->nullableTrim($data['driver_name'] ?? null),
                'driver_phone' => $this->nullableTrim($data['driver_phone'] ?? null),
                'service_type' => ServiceOrderServiceType::from((string) $data['service_type']),
                'payer_type' => ServiceOrderPayerType::from((string) $data['payer_type']),
                'mileage' => $mileage,
                'fuel_level' => $fuelLevel,
                'gas_level' => $gasLevel,
                'reported_issue' => trim((string) $data['reported_issue']),
                'diagnosis_notes' => $this->nullableTrim($data['diagnosis_notes'] ?? null),
                'status' => $initialStatus,
                'lock_version' => 1,
                'received_at' => $receivedAt,
                'recorded_at' => $recordedAt,
                'sent_to_sales_at' => $recordedAt,
                'manual_ticket_number' => $manualTicketNumber,
                'is_contingency' => $isContingency,
                'estimated_delivery_at' => $estimatedDeliveryAt,
            ]);

            if ($mileage > $vehicle->current_odometer_km) {
                $vehicle->current_odometer_km = $mileage;
                $vehicle->save();
            }

            // Automatically mark pending/sent maintenance reminders for this vehicle as `returned` (CA-10-04).
            $this->serviceReminderService->markReturnedForNewOrder($order, $actor);

            ServiceOrderStatusLog::query()->create([
                'branch_id' => $branchId,
                'service_order_id' => $order->id,
                'from_status' => null,
                'to_status' => $initialStatus,
                'reason' => $isContingency
                    ? "Ingreso en contingencia offline (ticket manual: {$manualTicketNumber})."
                    : ($initialStatus === ServiceOrderStatus::Quote ? 'Presupuesto inicial registrado.' : 'Recepción inicial en taller.'),
                'changed_by' => $actor->id,
                'changed_at' => $recordedAt,
            ]);

            /** @var array<string, mixed> $inspectionInput */
            $inspectionInput = is_array($data['inspection'] ?? null) ? $data['inspection'] : [];
            $inspectionAttributes = $this->buildInspectionAttributes($inspectionInput, $vehicle);

            $inspection = ServiceOrderInspection::query()->create([
                ...$inspectionAttributes,
                'branch_id' => $branchId,
                'service_order_id' => $order->id,
                'inspected_by' => $actor->id,
                'inspected_at' => $receivedAt,
            ]);

            if ($photoFiles !== []) {
                $this->photoService->storeManyWithinTransaction(
                    actor: $actor,
                    serviceOrder: $order,
                    inspection: $inspection,
                    files: $photoFiles,
                    captions: $photoCaptions,
                );
            }

            $this->auditLogger->log(
                logName: 'service_orders',
                event: 'service_order_created',
                description: "Orden de servicio {$order->order_code} registrada ({$initialStatus->value}).",
                subject: $order,
                causer: $actor,
                properties: [
                    'order_code' => $order->order_code,
                    'status' => $initialStatus->value,
                    'vehicle_id' => $vehicle->id,
                    'client_id' => $client->id,
                    'mileage' => $mileage,
                    'is_contingency' => $isContingency,
                ],
                branchId: $branchId,
            );

            if ($isContingency) {
                $this->auditLogger->log(
                    logName: 'service_orders',
                    event: 'service_order_contingency_recorded',
                    description: "Orden de contingencia offline {$order->order_code} auditada (ticket manual: ".($manualTicketNumber ?? 'N/D').').',
                    subject: $order,
                    causer: $actor,
                    properties: [
                        'order_code' => $order->order_code,
                        'manual_ticket_number' => $manualTicketNumber,
                        'received_at' => $receivedAt->toIso8601String(),
                        'recorded_at' => $recordedAt->toIso8601String(),
                        'delay_minutes' => (int) $receivedAt->diffInMinutes($recordedAt, false),
                        'vehicle_id' => $vehicle->id,
                        'client_id' => $client->id,
                    ],
                    branchId: $branchId,
                );
            }

            return $order->fresh(['branch', 'client', 'vehicle', 'leadEmployee', 'inspection', 'photos', 'statusLogs.changedBy']) ?? $order;
        });
    }

    /**
     * Updates mutable operational details of an open ServiceOrder with optimistic locking (409 Conflict on stale lock_version).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, ServiceOrder $serviceOrder, array $data): ServiceOrder
    {
        $expectedLockVersion = (int) $data['lock_version'];
        $timezone = (string) config('app.timezone', 'America/Lima');

        return DB::transaction(function () use ($actor, $serviceOrder, $data, $expectedLockVersion, $timezone): ServiceOrder {
            $locked = ServiceOrder::query()
                ->withoutBranchScope()
                ->whereKey($serviceOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->assertSameBranch($serviceOrder->branch_id);

            if ($locked->lock_version !== $expectedLockVersion) {
                throw ServiceOrderConflictException::staleVersion($expectedLockVersion, $locked->lock_version);
            }

            if ($locked->status->isTerminal()) {
                throw ValidationException::withMessages([
                    'status' => ServiceOrderException::terminalOrderCannotBeEdited($locked->status)->getMessage(),
                ]);
            }

            $leadEmployeeId = isset($data['lead_employee_id']) && is_numeric($data['lead_employee_id']) && (int) $data['lead_employee_id'] > 0
                ? (int) $data['lead_employee_id']
                : null;

            if ($leadEmployeeId !== null) {
                $this->assertValidBranchMechanic($locked->branch_id, $leadEmployeeId);
            }

            $estimatedDeliveryAt = isset($data['estimated_delivery_at']) && is_string($data['estimated_delivery_at']) && trim($data['estimated_delivery_at']) !== ''
                ? Carbon::parse($data['estimated_delivery_at'], $timezone)
                : null;

            $mileage = isset($data['mileage']) && is_numeric($data['mileage'])
                ? max(0, (int) $data['mileage'])
                : $locked->mileage;

            $gasLevel = array_key_exists('gas_level', $data)
                ? (is_string($data['gas_level']) && trim($data['gas_level']) !== '' ? FuelLevel::from($data['gas_level']) : null)
                : $locked->gas_level;

            $locked->fill([
                'lead_employee_id' => $leadEmployeeId,
                'driver_name' => $this->nullableTrim($data['driver_name'] ?? null),
                'driver_phone' => $this->nullableTrim($data['driver_phone'] ?? null),
                'service_type' => ServiceOrderServiceType::from((string) ($data['service_type'] ?? $locked->service_type->value)),
                'payer_type' => ServiceOrderPayerType::from((string) ($data['payer_type'] ?? $locked->payer_type->value)),
                'mileage' => $mileage,
                'fuel_level' => FuelLevel::from((string) ($data['fuel_level'] ?? $locked->fuel_level->value)),
                'gas_level' => $gasLevel,
                'reported_issue' => trim((string) ($data['reported_issue'] ?? $locked->reported_issue)),
                'diagnosis_notes' => $this->nullableTrim($data['diagnosis_notes'] ?? null),
                'estimated_delivery_at' => $estimatedDeliveryAt,
                'lock_version' => $locked->lock_version + 1,
            ]);

            $locked->save();

            $vehicle = Vehicle::query()->lockForUpdate()->find($locked->vehicle_id);
            if ($vehicle instanceof Vehicle && $mileage > $vehicle->current_odometer_km) {
                $vehicle->current_odometer_km = $mileage;
                $vehicle->save();
            }

            $this->auditLogger->log(
                logName: 'service_orders',
                event: 'service_order_updated',
                description: "Orden de servicio {$locked->order_code} actualizada (v{$locked->lock_version}).",
                subject: $locked,
                causer: $actor,
                properties: [
                    'order_code' => $locked->order_code,
                    'lock_version' => $locked->lock_version,
                    'lead_employee_id' => $locked->lead_employee_id,
                    'mileage' => $locked->mileage,
                ],
                branchId: $locked->branch_id,
            );

            return $locked->refresh();
        });
    }

    /**
     * Updates the Bajaj 3-wheel reception inspection checklist with optimistic locking (409 Conflict on stale lock_version).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateInspection(User $actor, ServiceOrder $serviceOrder, array $data): ServiceOrder
    {
        $expectedLockVersion = (int) $data['lock_version'];

        return DB::transaction(function () use ($actor, $serviceOrder, $data, $expectedLockVersion): ServiceOrder {
            $locked = ServiceOrder::query()
                ->withoutBranchScope()
                ->whereKey($serviceOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->assertSameBranch($serviceOrder->branch_id);

            if ($locked->lock_version !== $expectedLockVersion) {
                throw ServiceOrderConflictException::staleVersion($expectedLockVersion, $locked->lock_version);
            }

            if ($locked->status->isTerminal()) {
                throw ValidationException::withMessages([
                    'status' => ServiceOrderException::terminalOrderCannotBeEdited($locked->status)->getMessage(),
                ]);
            }

            $vehicle = Vehicle::query()->findOrFail($locked->vehicle_id);
            $attributes = $this->buildInspectionAttributes($data, $vehicle);

            $inspection = ServiceOrderInspection::query()
                ->withoutBranchScope()
                ->where('service_order_id', $locked->id)
                ->first();

            if ($inspection instanceof ServiceOrderInspection) {
                $inspection->fill($attributes);
                $inspection->save();
            } else {
                ServiceOrderInspection::query()->create([
                    ...$attributes,
                    'branch_id' => $locked->branch_id,
                    'service_order_id' => $locked->id,
                    'inspected_by' => $actor->id,
                    'inspected_at' => now(),
                ]);
            }

            $locked->lock_version = $locked->lock_version + 1;
            $locked->save();

            $this->auditLogger->log(
                logName: 'service_orders',
                event: 'service_order_inspection_updated',
                description: "Checklist de inspección actualizado en la orden {$locked->order_code}.",
                subject: $locked,
                causer: $actor,
                properties: [
                    'order_code' => $locked->order_code,
                    'lock_version' => $locked->lock_version,
                ],
                branchId: $locked->branch_id,
            );

            return $locked->refresh();
        });
    }

    /**
     * Transitions the ServiceOrder status via ServiceOrderStateMachine with optimistic locking and immutable logging.
     */
    public function transitionStatus(
        User $actor,
        ServiceOrder $serviceOrder,
        ServiceOrderStatus $toStatus,
        int $expectedLockVersion,
        ?string $reason = null,
    ): ServiceOrder {
        $cleanReason = $this->nullableTrim($reason);

        return DB::transaction(function () use ($actor, $serviceOrder, $toStatus, $expectedLockVersion, $cleanReason): ServiceOrder {
            $locked = ServiceOrder::query()
                ->withoutBranchScope()
                ->whereKey($serviceOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->assertSameBranch($serviceOrder->branch_id);

            if ($locked->lock_version !== $expectedLockVersion) {
                throw ServiceOrderConflictException::staleVersion($expectedLockVersion, $locked->lock_version);
            }

            $fromStatus = $locked->status;

            // CA-09-03: Block simple cancellation of any service order linked to an accepted/pending SUNAT electronic invoice
            // before generic terminal-state errors so the user is explicitly directed to Credit Note or SUNAT Void.
            if ($toStatus === ServiceOrderStatus::Cancelled) {
                $activeInvoice = Invoice::query()
                    ->withoutBranchScope()
                    ->where('service_order_id', $locked->id)
                    ->where('status', '!=', InvoiceStatus::Cancelled->value)
                    ->first();

                if ($activeInvoice instanceof Invoice) {
                    if (
                        $activeInvoice->document_type->isElectronicSunat()
                        && in_array($activeInvoice->electronic_status, [InvoiceElectronicStatus::Accepted, InvoiceElectronicStatus::Pending], true)
                    ) {
                        throw ValidationException::withMessages([
                            'to_status' => sprintf(
                                'No se permite anulación simple: la orden %s tiene el comprobante electrónico %s (%s). Debes emitir una Nota de Crédito o solicitar Comunicación de Baja / Resumen Diario de Baja.',
                                $locked->order_code,
                                $activeInvoice->full_number,
                                $activeInvoice->electronic_status->value,
                            ),
                        ]);
                    }

                    throw ValidationException::withMessages([
                        'to_status' => 'No se puede anular una orden que ya tiene un comprobante emitido activo.',
                    ]);
                }
            }

            try {
                $this->stateMachine->assertCanTransition($fromStatus, $toStatus, $cleanReason);
            } catch (ServiceOrderException $exception) {
                throw ValidationException::withMessages([
                    $toStatus->requiresReason() && $cleanReason === null ? 'reason' : 'to_status' => $exception->getMessage(),
                ]);
            }

            $transitionTime = now();

            $locked->status = $toStatus;
            $locked->lock_version = $locked->lock_version + 1;

            if ($toStatus === ServiceOrderStatus::Delivered) {
                $locked->delivered_at = $transitionTime;
            }

            if ($toStatus->isTerminal()) {
                $locked->closed_at = $transitionTime;
            }

            if (in_array($toStatus, [ServiceOrderStatus::Cancelled, ServiceOrderStatus::WithdrawnUnfinished, ServiceOrderStatus::Rejected], true) && $cleanReason !== null) {
                $locked->cancellation_reason = $cleanReason;
            }

            $locked->save();

            // Quote -> Received: atomically reserve all approved part_stock items (CA-07-01).
            if ($fromStatus === ServiceOrderStatus::Quote && $toStatus === ServiceOrderStatus::Received) {
                $this->itemService->reserveApprovedPartsForActivatedOrder($actor, $locked);
            }

            // Cancelled / Withdrawn / Rejected: atomically release 100% of active stock reservations (CA-07-02).
            if (in_array($toStatus, [ServiceOrderStatus::Cancelled, ServiceOrderStatus::WithdrawnUnfinished, ServiceOrderStatus::Rejected], true)) {
                $this->itemService->releaseAllActiveReservations(
                    actor: $actor,
                    lockedOrder: $locked,
                    reason: "Liberación automática por paso de orden {$locked->order_code} a {$toStatus->value}.",
                );
            }

            ServiceOrderStatusLog::query()->create([
                'branch_id' => $locked->branch_id,
                'service_order_id' => $locked->id,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'reason' => $cleanReason,
                'changed_by' => $actor->id,
                'changed_at' => $transitionTime,
            ]);

            $this->auditLogger->log(
                logName: 'service_orders',
                event: 'service_order_status_changed',
                description: "Orden {$locked->order_code}: cambio de estado '{$fromStatus->value}' -> '{$toStatus->value}'.",
                subject: $locked,
                causer: $actor,
                properties: [
                    'order_code' => $locked->order_code,
                    'from_status' => $fromStatus->value,
                    'to_status' => $toStatus->value,
                    'reason' => $cleanReason,
                    'lock_version' => $locked->lock_version,
                ],
                branchId: $locked->branch_id,
            );

            return $locked->refresh();
        });
    }

    /**
     * Cross-branch technical history for a Bajaj mototaxi strictly hiding costs, prices, and financial amounts (R-BR-02).
     *
     * @return list<array{
     *     id: int,
     *     order_code: string,
     *     branch_code: string,
     *     branch_name: string,
     *     is_same_branch: bool,
     *     can_open_order: bool,
     *     received_at: string,
     *     mileage: int,
     *     service_type: string,
     *     status: string,
     *     reported_issue: string,
     *     diagnosis_notes: string,
     *     mechanic_name: ?string,
     *     parts_summary: list<array{description: string, quantity: string, unit_code: string, item_type: string}>,
     *     labor_summary: list<array{description: string, mechanic_name: ?string}>
     * }>
     */
    public function technicalHistoryForVehicle(
        Vehicle $vehicle,
        User $actor,
        ?int $activeBranchId,
        bool $isGlobalView,
    ): array {
        $timezone = (string) config('app.timezone', 'America/Lima');
        $canViewOrders = $actor->can('service_orders.view');

        return array_values(
            ServiceOrder::query()
                ->withoutBranchScope()
                ->where('vehicle_id', $vehicle->id)
                ->with([
                    'branch:id,code,name',
                    'leadEmployee' => static function ($employeeQuery): void {
                        $employeeQuery->withoutBranchScope()->select(['id', 'branch_id', 'full_name']);
                    },
                    'items' => static function ($itemsQuery): void {
                        $itemsQuery
                            ->withoutBranchScope()
                            ->where('approval_status', ServiceOrderItemApprovalStatus::Approved->value)
                            ->with([
                                'employee' => static function ($empQuery): void {
                                    $empQuery->withoutBranchScope()->select(['id', 'branch_id', 'full_name']);
                                },
                            ])
                            ->select([
                                'id',
                                'branch_id',
                                'service_order_id',
                                'item_type',
                                'approval_status',
                                'employee_id',
                                'description',
                                'sunat_unit_code',
                                'quantity',
                                'sort_order',
                            ]);
                    },
                ])
                ->orderByDesc('received_at')
                ->orderByDesc('id')
                ->limit(50)
                ->get()
                ->map(static function (ServiceOrder $order) use ($timezone, $canViewOrders, $activeBranchId, $isGlobalView): array {
                    $isSameBranch = $activeBranchId !== null && $order->branch_id === $activeBranchId;

                    $partsSummary = [];
                    $laborSummary = [];

                    foreach ($order->items as $item) {
                        if ($item->item_type->isPartForHistory()) {
                            $partsSummary[] = [
                                'description' => $item->description,
                                'quantity' => $item->quantity,
                                'unit_code' => $item->sunat_unit_code->value,
                                'item_type' => $item->item_type->value,
                            ];
                        } elseif ($item->item_type === ServiceOrderItemType::Labor) {
                            $laborSummary[] = [
                                'description' => $item->description,
                                'mechanic_name' => $item->employee?->full_name,
                            ];
                        }
                    }

                    return [
                        'id' => $order->id,
                        'order_code' => $order->order_code,
                        'branch_code' => $order->branch->code,
                        'branch_name' => $order->branch->name,
                        'is_same_branch' => $isSameBranch,
                        'can_open_order' => $canViewOrders && ($isSameBranch || $isGlobalView),
                        'received_at' => $order->received_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                        'mileage' => $order->mileage,
                        'service_type' => $order->service_type->value,
                        'status' => $order->status->value,
                        'reported_issue' => $order->reported_issue,
                        'diagnosis_notes' => $order->diagnosis_notes ?? '',
                        'mechanic_name' => $order->leadEmployee?->full_name,
                        'parts_summary' => $partsSummary,
                        'labor_summary' => $laborSummary,
                    ];
                })
                ->all(),
        );
    }

    private function assertValidBranchMechanic(int $branchId, int $employeeId): void
    {
        $employee = Employee::query()
            ->withoutBranchScope()
            ->whereKey($employeeId)
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->first();

        if (! $employee instanceof Employee) {
            throw ValidationException::withMessages([
                'lead_employee_id' => ServiceOrderException::crossBranchMechanic()->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function buildInspectionAttributes(array $input, Vehicle $vehicle): array
    {
        $attributes = [];
        $usesGas = $vehicle->fuel_type->value !== 'gasoline';

        foreach (ServiceOrderInspection::CHECKLIST_FIELDS as $field) {
            $default = match ($field) {
                'radio_speakers' => InspectionItemStatus::NotApplicable,
                'gas_tank_valve' => $usesGas ? InspectionItemStatus::Ok : InspectionItemStatus::NotApplicable,
                default => InspectionItemStatus::Ok,
            };

            $raw = $input[$field] ?? null;
            $attributes[$field] = is_string($raw) && in_array($raw, InspectionItemStatus::values(), true)
                ? InspectionItemStatus::from($raw)
                : $default;
        }

        $rawTags = is_array($input['exterior_condition_tags'] ?? null) ? $input['exterior_condition_tags'] : [];
        $validTags = array_values(array_unique(array_filter(
            $rawTags,
            static fn (mixed $tag): bool => is_string($tag) && in_array($tag, ExteriorConditionTag::values(), true),
        )));

        $attributes['exterior_condition_tags'] = $validTags;
        $attributes['exterior_notes'] = $this->nullableTrim($input['exterior_notes'] ?? null);
        $attributes['valuables_notes'] = $this->nullableTrim($input['valuables_notes'] ?? null);

        return $attributes;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function nullableUpperTrim(mixed $value): ?string
    {
        $trimmed = $this->nullableTrim($value);

        return $trimmed === null ? null : strtoupper($trimmed);
    }
}
