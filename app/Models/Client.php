<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DocumentType;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Shared clients catalog (no branch_id per R-BR-01).
 *
 * @property int $id
 * @property DocumentType $document_type
 * @property string $document_number
 * @property string $full_name
 * @property string|null $phone_whatsapp
 * @property string|null $address
 * @property string|null $email
 * @property string|null $notes
 * @property bool $whatsapp_operational_consent
 * @property bool $whatsapp_marketing_consent
 * @property Carbon|null $consent_recorded_at
 * @property bool $is_active
 * @property bool $is_anonymized
 * @property Carbon|null $anonymized_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'document_type',
    'document_number',
    'full_name',
    'phone_whatsapp',
    'address',
    'email',
    'notes',
    'whatsapp_operational_consent',
    'whatsapp_marketing_consent',
    'consent_recorded_at',
    'is_active',
    'is_anonymized',
    'anonymized_at',
])]
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'whatsapp_operational_consent' => 'boolean',
            'whatsapp_marketing_consent' => 'boolean',
            'consent_recorded_at' => 'datetime',
            'is_active' => 'boolean',
            'is_anonymized' => 'boolean',
            'anonymized_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Keep audit clean of unnecessary contact PII (R-TECH-03).
        return LogOptions::defaults()
            ->useLogName('clients')
            ->logOnly([
                'document_type',
                'whatsapp_operational_consent',
                'whatsapp_marketing_consent',
                'is_active',
                'is_anonymized',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * @return HasMany<Vehicle, $this>
     */
    public function ownedVehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'current_owner_id');
    }

    /**
     * @return HasMany<VehicleOwner, $this>
     */
    public function vehicleOwnerships(): HasMany
    {
        return $this->hasMany(VehicleOwner::class);
    }
}
