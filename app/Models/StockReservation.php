<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StockReservationStatus;
use Carbon\CarbonImmutable;
use Database\Factories\StockReservationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Idempotent branch-isolated stock reservation (R-BR-01 / R-INV-02).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $product_id
 * @property string $quantity
 * @property StockReservationStatus $status
 * @property string $reference_type
 * @property int $reference_id
 * @property string|null $idempotency_key
 * @property int|null $user_id
 * @property CarbonImmutable|null $released_at
 * @property CarbonImmutable|null $committed_at
 * @property string|null $notes
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Branch $branch
 * @property-read Product $product
 * @property-read User|null $user
 * @property-read StockMovement|null $commitMovement
 */
#[Fillable([
    'branch_id',
    'product_id',
    'quantity',
    'status',
    'reference_type',
    'reference_id',
    'idempotency_key',
    'user_id',
    'released_at',
    'committed_at',
    'notes',
])]
class StockReservation extends BranchScopedModel
{
    /** @use HasFactory<StockReservationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'status' => StockReservationStatus::class,
            'released_at' => 'datetime',
            'committed_at' => 'datetime',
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
     * @return HasOne<StockMovement, $this>
     */
    public function commitMovement(): HasOne
    {
        return $this->hasOne(StockMovement::class, 'stock_reservation_id');
    }
}
