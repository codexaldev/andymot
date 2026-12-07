<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StockMovementType;
use App\Exceptions\InventoryException;
use Database\Factories\StockMovementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Strictly immutable branch-isolated Kardex ledger (R-BR-01 / R-INV-03 / R-INV-04).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $product_id
 * @property int|null $stock_reservation_id
 * @property StockMovementType $movement_type
 * @property string $quantity
 * @property string $unit_cost
 * @property string $total_cost
 * @property string $stock_before
 * @property string $stock_after
 * @property string $avg_cost_before
 * @property string $avg_cost_after
 * @property Carbon $movement_date
 * @property Carbon $document_date
 * @property string|null $reference_type
 * @property int|null $reference_id
 * @property int|null $user_id
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property-read Branch $branch
 * @property-read Product $product
 * @property-read User|null $user
 * @property-read StockReservation|null $reservation
 */
#[Fillable([
    'branch_id',
    'product_id',
    'stock_reservation_id',
    'movement_type',
    'quantity',
    'unit_cost',
    'total_cost',
    'stock_before',
    'stock_after',
    'avg_cost_before',
    'avg_cost_after',
    'movement_date',
    'document_date',
    'reference_type',
    'reference_id',
    'user_id',
    'notes',
])]
class StockMovement extends BranchScopedModel
{
    /** @use HasFactory<StockMovementFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw InventoryException::immutableLedger();
        });

        static::deleting(static function (): never {
            throw InventoryException::immutableLedger();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'movement_type' => StockMovementType::class,
            'quantity' => 'decimal:4',
            'unit_cost' => 'decimal:4',
            'total_cost' => 'decimal:4',
            'stock_before' => 'decimal:4',
            'stock_after' => 'decimal:4',
            'avg_cost_before' => 'decimal:4',
            'avg_cost_after' => 'decimal:4',
            'movement_date' => 'datetime',
            'document_date' => 'date',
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<StockReservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(StockReservation::class, 'stock_reservation_id');
    }
}
