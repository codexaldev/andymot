<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ServiceCategory;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Shared workshop labor / services catalog using SUNAT unit ZZ (R-BR-01 / R-TAX-05).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property ServiceCategory $category
 * @property string|null $description
 * @property SunatUnitCode $sunat_unit_code
 * @property TaxAffectation $tax_affectation
 * @property string $base_price
 * @property int $estimated_minutes
 * @property bool $applies_detraction
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, BranchServicePrice> $branchPrices
 */
#[Fillable([
    'code',
    'name',
    'category',
    'description',
    'sunat_unit_code',
    'tax_affectation',
    'base_price',
    'estimated_minutes',
    'applies_detraction',
    'is_active',
])]
class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => ServiceCategory::class,
            'sunat_unit_code' => SunatUnitCode::class,
            'tax_affectation' => TaxAffectation::class,
            'base_price' => 'decimal:4',
            'estimated_minutes' => 'integer',
            'applies_detraction' => 'boolean',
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
                'category',
                'sunat_unit_code',
                'tax_affectation',
                'base_price',
                'estimated_minutes',
                'applies_detraction',
                'is_active',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * @return HasMany<BranchServicePrice, $this>
     */
    public function branchPrices(): HasMany
    {
        return $this->hasMany(BranchServicePrice::class);
    }
}
