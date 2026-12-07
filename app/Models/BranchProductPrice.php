<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\BranchProductPriceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Optional branch-level sale price override for a shared catalog product (R-BR-01 / CA-04-03).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $product_id
 * @property string $sale_price
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Branch $branch
 * @property-read Product $product
 * @property-read User|null $updater
 */
#[Fillable([
    'branch_id',
    'product_id',
    'sale_price',
    'updated_by',
])]
class BranchProductPrice extends BranchScopedModel
{
    /** @use HasFactory<BranchProductPriceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sale_price' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
