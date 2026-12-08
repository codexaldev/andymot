<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ServiceOrderServiceType;
use Carbon\CarbonInterface;
use Database\Factories\MaintenanceKitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Shared Bajaj 3-wheel maintenance kit catalog (no branch_id per R-BR-01).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property ServiceOrderServiceType $service_type
 * @property list<string>|null $compatible_models
 * @property int|null $recommended_interval_km
 * @property int $estimated_minutes
 * @property bool $is_active
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Collection<int, MaintenanceKitItem> $items
 */
#[Fillable([
    'code',
    'name',
    'description',
    'service_type',
    'compatible_models',
    'recommended_interval_km',
    'estimated_minutes',
    'is_active',
])]
class MaintenanceKit extends Model
{
    /** @use HasFactory<MaintenanceKitFactory> */
    use HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'service_type' => ServiceOrderServiceType::class,
            'compatible_models' => 'array',
            'recommended_interval_km' => 'integer',
            'estimated_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('catalog')
            ->logOnly([
                'code',
                'name',
                'service_type',
                'recommended_interval_km',
                'estimated_minutes',
                'is_active',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * @return HasMany<MaintenanceKitItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(MaintenanceKitItem::class)->orderBy('sort_order')->orderBy('id');
    }
}
