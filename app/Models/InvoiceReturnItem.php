<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReturnException;
use Carbon\CarbonInterface;
use Database\Factories\InvoiceReturnItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Branch-isolated immutable customer return line preserving original cost_price_snapshot (CA-08A-03).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $invoice_return_id
 * @property int $invoice_item_id
 * @property int|null $product_id
 * @property int|null $stock_movement_id
 * @property string $quantity
 * @property string $unit_price
 * @property string $line_total
 * @property string|null $cost_price_snapshot
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Branch $branch
 * @property-read InvoiceReturn $invoiceReturn
 * @property-read InvoiceItem $invoiceItem
 * @property-read Product|null $product
 * @property-read StockMovement|null $stockMovement
 */
#[Fillable([
    'branch_id',
    'invoice_return_id',
    'invoice_item_id',
    'product_id',
    'stock_movement_id',
    'quantity',
    'unit_price',
    'line_total',
    'cost_price_snapshot',
])]
class InvoiceReturnItem extends BranchScopedModel
{
    /** @use HasFactory<InvoiceReturnItemFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(static function (self $item): void {
            $parent = InvoiceReturn::query()
                ->withoutBranchScope()
                ->select(['id', 'branch_id'])
                ->find($item->invoice_return_id);

            if ($parent instanceof InvoiceReturn) {
                if (! is_numeric($item->getAttribute('branch_id'))) {
                    $item->branch_id = $parent->branch_id;
                }

                $item->assertSameBranch($parent->branch_id);
            }
        });

        static::updating(static function (self $item): never {
            throw ReturnException::immutableReturn('#'.$item->invoice_return_id);
        });

        static::deleting(static function (self $item): never {
            throw ReturnException::immutableReturn('#'.$item->invoice_return_id);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_price' => 'decimal:4',
            'line_total' => 'decimal:2',
            'cost_price_snapshot' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<InvoiceReturn, $this>
     */
    public function invoiceReturn(): BelongsTo
    {
        return $this->belongsTo(InvoiceReturn::class);
    }

    /**
     * @return BelongsTo<InvoiceItem, $this>
     */
    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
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
}
