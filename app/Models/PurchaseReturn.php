<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReturnException;
use Carbon\CarbonInterface;
use Database\Factories\PurchaseReturnFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Branch-isolated immutable supplier return reducing AP payable balance (R-INV-04 #4).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $purchase_id
 * @property int $purchase_item_id
 * @property int $product_id
 * @property int $stock_movement_id
 * @property string $quantity
 * @property string $unit_cost_pen
 * @property string $return_total_pen
 * @property string $reason
 * @property int $returned_by
 * @property CarbonInterface $returned_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Branch $branch
 * @property-read Purchase $purchase
 * @property-read PurchaseItem $purchaseItem
 * @property-read Product $product
 * @property-read StockMovement $stockMovement
 * @property-read User $returner
 */
#[Fillable([
    'branch_id',
    'purchase_id',
    'purchase_item_id',
    'product_id',
    'stock_movement_id',
    'quantity',
    'unit_cost_pen',
    'return_total_pen',
    'reason',
    'returned_by',
    'returned_at',
])]
class PurchaseReturn extends BranchScopedModel
{
    /** @use HasFactory<PurchaseReturnFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(static function (self $return): void {
            $purchase = Purchase::query()
                ->withoutBranchScope()
                ->select(['id', 'branch_id'])
                ->find($return->purchase_id);

            if ($purchase instanceof Purchase) {
                if (! is_numeric($return->getAttribute('branch_id'))) {
                    $return->branch_id = $purchase->branch_id;
                }

                $return->assertSameBranch($purchase->branch_id);
            }
        });

        static::updating(static function (self $return): never {
            throw ReturnException::immutableReturn('PR-'.$return->id);
        });

        static::deleting(static function (self $return): never {
            throw ReturnException::immutableReturn('PR-'.$return->id);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_cost_pen' => 'decimal:4',
            'return_total_pen' => 'decimal:2',
            'returned_at' => 'datetime',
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
     * @return BelongsTo<PurchaseItem, $this>
     */
    public function purchaseItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseItem::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<StockMovement, $this>
     */
    public function stockMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function returner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
    }
}
