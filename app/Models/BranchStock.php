<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\BranchStockFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Branch-isolated product inventory with STORED generated available_stock (R-BR-01 / R-INV-01).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $product_id
 * @property string $physical_stock
 * @property string $reserved_stock
 * @property string $available_stock
 * @property string $average_cost
 * @property string $min_stock
 * @property string|null $bin_location
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Branch $branch
 * @property-read Product $product
 */
#[Fillable([
    'branch_id',
    'product_id',
    'physical_stock',
    'reserved_stock',
    'average_cost',
    'min_stock',
    'bin_location',
])]
class BranchStock extends BranchScopedModel
{
    /** @use HasFactory<BranchStockFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'physical_stock' => 'decimal:4',
            'reserved_stock' => 'decimal:4',
            'available_stock' => 'decimal:4',
            'average_cost' => 'decimal:4',
            'min_stock' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
