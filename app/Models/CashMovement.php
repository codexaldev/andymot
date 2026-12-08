<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CashMovementType;
use App\Enums\PaymentDirection;
use App\Exceptions\CashRegisterException;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Strictly immutable branch-isolated cash register ledger (R-BR-01 / CA-08B-01).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $cash_register_id
 * @property int|null $payment_id
 * @property PaymentDirection $direction
 * @property CashMovementType $movement_type
 * @property string $amount
 * @property string $concept
 * @property string|null $reference_document
 * @property string|null $notes
 * @property int $recorded_by
 * @property CarbonInterface $occurred_at
 * @property CarbonInterface|null $created_at
 * @property-read Branch $branch
 * @property-read CashRegister $cashRegister
 * @property-read Payment|null $payment
 * @property-read User $recordedBy
 */
#[Fillable([
    'branch_id',
    'cash_register_id',
    'payment_id',
    'direction',
    'movement_type',
    'amount',
    'concept',
    'reference_document',
    'notes',
    'recorded_by',
    'occurred_at',
])]
class CashMovement extends BranchScopedModel
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(static function (self $movement): never {
            throw CashRegisterException::immutableMovement($movement->id);
        });

        static::deleting(static function (self $movement): never {
            throw CashRegisterException::immutableMovement($movement->id);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => PaymentDirection::class,
            'movement_type' => CashMovementType::class,
            'amount' => 'decimal:2',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CashRegister, $this>
     */
    public function cashRegister(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class);
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
