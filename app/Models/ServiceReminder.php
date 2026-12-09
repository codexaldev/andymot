<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Branch-isolated preventive maintenance reminder for Bajaj 3-wheel vehicles (CA-10-04).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $vehicle_id
 * @property int $client_id
 * @property int|null $source_service_order_id
 * @property int|null $returned_service_order_id
 * @property ReminderType $reminder_type
 * @property string $title
 * @property CarbonInterface|null $due_at
 * @property int|null $due_mileage_km
 * @property ReminderStatus $status
 * @property CarbonInterface|null $sent_at
 * @property CarbonInterface|null $returned_at
 * @property string|null $notes
 * @property int $created_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Branch $branch
 * @property-read Vehicle $vehicle
 * @property-read Client $client
 * @property-read ServiceOrder|null $sourceServiceOrder
 * @property-read ServiceOrder|null $returnedServiceOrder
 * @property-read User $creator
 */
#[Fillable([
    'branch_id',
    'vehicle_id',
    'client_id',
    'source_service_order_id',
    'returned_service_order_id',
    'reminder_type',
    'title',
    'due_at',
    'due_mileage_km',
    'status',
    'sent_at',
    'returned_at',
    'notes',
    'created_by',
])]
class ServiceReminder extends BranchScopedModel
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reminder_type' => ReminderType::class,
            'status' => ReminderStatus::class,
            'due_at' => 'date',
            'due_mileage_km' => 'integer',
            'sent_at' => 'datetime',
            'returned_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<ServiceOrder, $this>
     */
    public function sourceServiceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class, 'source_service_order_id');
    }

    /**
     * @return BelongsTo<ServiceOrder, $this>
     */
    public function returnedServiceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class, 'returned_service_order_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
