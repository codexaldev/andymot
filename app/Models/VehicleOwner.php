<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\VehicleOwnerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Atomic ownership history for mototaxis (shared, no branch_id per R-BR-01).
 *
 * @property int $id
 * @property int $vehicle_id
 * @property int $client_id
 * @property Carbon $started_at
 * @property Carbon|null $ended_at
 * @property bool $is_current
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Vehicle $vehicle
 * @property-read Client $client
 */
#[Fillable([
    'vehicle_id',
    'client_id',
    'started_at',
    'ended_at',
    'is_current',
    'notes',
])]
class VehicleOwner extends Model
{
    /** @use HasFactory<VehicleOwnerFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'is_current' => 'boolean',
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
}
