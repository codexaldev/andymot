<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TaxAffectation;
use App\Exceptions\InventoryException;
use Database\Factories\PurchaseItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Branch-isolated purchase line inheriting and enforcing parent purchase branch_id (R-BR-01).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $purchase_id
 * @property int $product_id
 * @property string $quantity
 * @property string $unit_cost
 * @property string $unit_cost_pen
 * @property TaxAffectation $tax_affectation
 * @property string $line_subtotal
 * @property string $line_tax
 * @property string $line_total
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Branch $branch
 * @property-read Purchase $purchase
 * @property-read Product $product
 */
#[Fillable([
    'branch_id',
    'purchase_id',
    'product_id',
    'quantity',
    'unit_cost',
    'unit_cost_pen',
    'tax_affectation',
    'line_subtotal',
    'line_tax',
    'line_total',
])]
class PurchaseItem extends BranchScopedModel
{
    /** @use HasFactory<PurchaseItemFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(static function (self $item): void {
            $parentBranchId = Purchase::query()
                ->withoutBranchScope()
                ->whereKey($item->purchase_id)
                ->value('branch_id');

            if (is_numeric($parentBranchId) && (int) $parentBranchId !== (int) $item->branch_id) {
                throw InventoryException::crossBranchViolation();
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_cost' => 'decimal:4',
            'unit_cost_pen' => 'decimal:4',
            'tax_affectation' => TaxAffectation::class,
            'line_subtotal' => 'decimal:2',
            'line_tax' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Purchase, $this>
     */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
