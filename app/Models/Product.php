<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProductOrigin;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Shared spare-parts and supplies catalog with mandatory SUNAT unit code & IGV affectation (R-BR-01 / R-TAX-05).
 *
 * @property int $id
 * @property int|null $product_category_id
 * @property string $sku
 * @property string|null $barcode
 * @property string|null $bajaj_oem_code
 * @property string $name
 * @property string|null $description
 * @property ProductOrigin $origin
 * @property list<string>|null $compatible_models
 * @property SunatUnitCode $sunat_unit_code
 * @property bool $is_fractional
 * @property TaxAffectation $tax_affectation
 * @property string $base_sale_price
 * @property string $preferential_sale_price
 * @property string $vip_sale_price
 * @property string $cost_price
 * @property string $minimum_stock
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ProductCategory|null $category
 * @property-read Collection<int, BranchProductPrice> $branchPrices
 */
#[Fillable([
    'product_category_id',
    'sku',
    'barcode',
    'bajaj_oem_code',
    'name',
    'description',
    'origin',
    'compatible_models',
    'sunat_unit_code',
    'is_fractional',
    'tax_affectation',
    'base_sale_price',
    'preferential_sale_price',
    'vip_sale_price',
    'cost_price',
    'minimum_stock',
    'is_active',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'origin' => ProductOrigin::class,
            'compatible_models' => 'array',
            'sunat_unit_code' => SunatUnitCode::class,
            'is_fractional' => 'boolean',
            'tax_affectation' => TaxAffectation::class,
            'base_sale_price' => 'decimal:4',
            'preferential_sale_price' => 'decimal:4',
            'vip_sale_price' => 'decimal:4',
            'cost_price' => 'decimal:4',
            'minimum_stock' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('catalog')
            ->logOnly([
                'product_category_id',
                'sku',
                'barcode',
                'bajaj_oem_code',
                'name',
                'origin',
                'sunat_unit_code',
                'is_fractional',
                'tax_affectation',
                'base_sale_price',
                'preferential_sale_price',
                'vip_sale_price',
                'cost_price',
                'minimum_stock',
                'is_active',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * @return BelongsTo<ProductCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    /**
     * @return HasMany<BranchProductPrice, $this>
     */
    public function branchPrices(): HasMany
    {
        return $this->hasMany(BranchProductPrice::class);
    }
}
