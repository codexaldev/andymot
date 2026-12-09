<?php

declare(strict_types=1);

namespace App\Services\Workshop;

use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Models\Client;
use App\Models\ServiceOrder;
use App\Models\ServiceReminder;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Manages preventive maintenance reminders (+1/+3/+6 months or mileage) and automatic `returned` tracking (CA-10-04).
 */
final readonly class ServiceReminderService
{
    public function __construct(
        private AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, int $branchId, array $data): ServiceReminder
    {
        $type = ReminderType::from((string) ($data['reminder_type'] ?? ReminderType::ThreeMonths->value));
        $vehicleId = (int) $data['vehicle_id'];
        $vehicle = Vehicle::query()->findOrFail($vehicleId);

        $clientId = isset($data['client_id']) && is_numeric($data['client_id']) && (int) $data['client_id'] > 0
            ? (int) $data['client_id']
            : ($vehicle->current_owner_id ?? 0);

        if ($clientId <= 0 || ! Client::query()->whereKey($clientId)->exists()) {
            throw ValidationException::withMessages([
                'client_id' => 'La mototaxi debe tener un cliente asociado para crear el recordatorio.',
            ]);
        }

        $sourceOrderId = isset($data['source_service_order_id']) && is_numeric($data['source_service_order_id']) && (int) $data['source_service_order_id'] > 0
            ? (int) $data['source_service_order_id']
            : null;

        if ($sourceOrderId !== null) {
            $order = ServiceOrder::query()->withoutBranchScope()->findOrFail($sourceOrderId);
            if ($order->branch_id !== $branchId) {
                throw new AuthorizationException('La orden origen pertenece a otra sucursal.');
            }
        }

        $timezone = (string) config('app.timezone', 'America/Lima');
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $dueAt = null;

        if (isset($data['due_at']) && is_string($data['due_at']) && trim($data['due_at']) !== '') {
            $dueAt = CarbonImmutable::parse($data['due_at'], $timezone)->toDateString();
        } else {
            $dueAt = match ($type) {
                ReminderType::OneMonth => $today->addMonth()->toDateString(),
                ReminderType::ThreeMonths => $today->addMonths(3)->toDateString(),
                ReminderType::SixMonths => $today->addMonths(6)->toDateString(),
                default => null,
            };
        }

        $dueMileageKm = isset($data['due_mileage_km']) && is_numeric($data['due_mileage_km']) && (int) $data['due_mileage_km'] > 0
            ? (int) $data['due_mileage_km']
            : null;

        if ($dueAt === null && $dueMileageKm === null) {
            throw ValidationException::withMessages([
                'due_at' => 'Debes indicar una fecha objetivo o kilometraje próximo.',
            ]);
        }

        $title = isset($data['title']) && is_string($data['title']) && trim($data['title']) !== ''
            ? trim($data['title'])
            : match ($type) {
                ReminderType::OneMonth => 'Mantenimiento preventivo (1 mes)',
                ReminderType::ThreeMonths => 'Mantenimiento preventivo (3 meses)',
                ReminderType::SixMonths => 'Mantenimiento preventivo (6 meses)',
                ReminderType::Mileage => 'Control por kilometraje',
                ReminderType::Custom => 'Recordatorio de taller',
            };

        $reminder = ServiceReminder::query()->create([
            'branch_id' => $branchId,
            'vehicle_id' => $vehicle->id,
            'client_id' => $clientId,
            'source_service_order_id' => $sourceOrderId,
            'reminder_type' => $type,
            'title' => $title,
            'due_at' => $dueAt,
            'due_mileage_km' => $dueMileageKm,
            'status' => ReminderStatus::Pending,
            'notes' => isset($data['notes']) && is_string($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
            'created_by' => $actor->id,
        ]);

        $this->auditLogger->log(
            logName: 'reminders',
            event: 'service_reminder_created',
            description: "Recordatorio {$reminder->title} programado para {$vehicle->brand} {$vehicle->model}.",
            subject: $reminder,
            causer: $actor,
            properties: [
                'vehicle_id' => $vehicle->id,
                'reminder_type' => $type->value,
                'due_at' => $dueAt,
                'due_mileage_km' => $dueMileageKm,
            ],
            branchId: $branchId,
        );

        return $reminder;
    }

    /**
     * Automatically marks open reminders for this vehicle as `returned` when a new service order enters the workshop (CA-10-04).
     */
    public function markReturnedForNewOrder(ServiceOrder $order, User $actor): int
    {
        $openReminders = ServiceReminder::query()
            ->withoutBranchScope()
            ->where('vehicle_id', $order->vehicle_id)
            ->whereIn('status', [ReminderStatus::Pending->value, ReminderStatus::Sent->value])
            ->where(static function ($q) use ($order): void {
                $q->whereNull('source_service_order_id')
                    ->orWhere('source_service_order_id', '!=', $order->id);
            })
            ->get();

        $count = 0;
        $now = now();

        foreach ($openReminders as $reminder) {
            $reminder->status = ReminderStatus::Returned;
            $reminder->returned_service_order_id = $reminder->branch_id === $order->branch_id ? $order->id : null;
            $reminder->returned_at = $now;
            $reminder->save();

            $this->auditLogger->log(
                logName: 'reminders',
                event: 'service_reminder_returned',
                description: "Recordatorio #{$reminder->id} marcado como retornado al ingresar orden {$order->order_code}.",
                subject: $reminder,
                causer: $actor,
                properties: [
                    'service_order_id' => $order->id,
                    'order_code' => $order->order_code,
                    'vehicle_id' => $order->vehicle_id,
                ],
                branchId: $reminder->branch_id,
            );

            $count++;
        }

        return $count;
    }

    public function markSent(User $actor, ServiceReminder $reminder, int $branchId): ServiceReminder
    {
        if ($reminder->branch_id !== $branchId) {
            throw new AuthorizationException('No puedes gestionar recordatorios de otra sucursal.');
        }

        if ($reminder->status === ReminderStatus::Pending) {
            $reminder->status = ReminderStatus::Sent;
            $reminder->sent_at = now();
            $reminder->save();

            $this->auditLogger->log(
                logName: 'reminders',
                event: 'service_reminder_sent',
                description: "Recordatorio #{$reminder->id} marcado como enviado por WhatsApp.",
                subject: $reminder,
                causer: $actor,
                properties: ['vehicle_id' => $reminder->vehicle_id],
                branchId: $branchId,
            );
        }

        return $reminder->refresh();
    }

    public function dismiss(User $actor, ServiceReminder $reminder, int $branchId): ServiceReminder
    {
        if ($reminder->branch_id !== $branchId) {
            throw new AuthorizationException('No puedes gestionar recordatorios de otra sucursal.');
        }

        if (in_array($reminder->status, [ReminderStatus::Pending, ReminderStatus::Sent], true)) {
            $reminder->status = ReminderStatus::Dismissed;
            $reminder->save();
        }

        return $reminder->refresh();
    }
}
