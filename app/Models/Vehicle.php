<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FuelType;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Shared Bajaj 3-wheel mototaxi catalog (no branch_id per R-BR-01).
 *
 * @property int $id
 * @property string|null $plate
 * @property string|null $vin
 * @property string|null $engine_number
 * @property string|null $municipal_code
 * @property string $brand
 * @property string $model
 * @property int|null $year
 * @property string|null $color
 * @property int|null $engine_displacement_cc
 * @property FuelType $fuel_type
 * @property int $current_odometer_km
 * @property int|null $current_owner_id
 * @property string|null $notes
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Client|null $currentOwner
 */
#[Fillable([
    'plate',
    'vin',
    'engine_number',
    'municipal_code',
    'brand',
    'model',
    'year',
    'color',
    'engine_displacement_cc',
    'fuel_type',
    'current_odometer_km',
    'current_owner_id',
    'notes',
    'is_active',
])]
class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'engine_displacement_cc' => 'integer',
            'fuel_type' => FuelType::class,
            'current_odometer_km' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('vehicles')
            ->logOnly([
                'plate',
                'vin',
                'engine_number',
                'municipal_code',
                'brand',
                'model',
                'year',
                'color',
                'fuel_type',
                'current_odometer_km',
                'current_owner_id',
                'is_active',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function currentOwner(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'current_owner_id');
    }

    /**
     * @return HasMany<VehicleOwner, $this>
     */
    public function ownershipHistory(): HasMany
    {
        return $this->hasMany(VehicleOwner::class)->orderByDesc('started_at')->orderByDesc('id');
    }

    /**
     * @return HasMany<ServiceOrder, $this>
     */
    public function serviceOrders(): HasMany
    {
        return $this->hasMany(ServiceOrder::class)->orderByDesc('received_at')->orderByDesc('id');
    }
}
