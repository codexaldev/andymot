<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CashRegisterStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Branch-isolated standard petty cash register (R-BR-01 / CA-08B-01).
 *
 * @property int $id
 * @property int $branch_id
 * @property string $register_code
 * @property CashRegisterStatus $status
 * @property int|null $open_branch_lock
 * @property int $opened_by
 * @property CarbonInterface $opened_at
 * @property string $opening_amount
 * @property string|null $opening_notes
 * @property int|null $closed_by
 * @property CarbonInterface|null $closed_at
 * @property string|null $expected_closing_amount
 * @property string|null $counted_closing_amount
 * @property string|null $discrepancy_amount
 * @property string|null $closing_notes
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Branch $branch
 * @property-read User $openedBy
 * @property-read User|null $closedBy
 * @property-read Collection<int, CashMovement> $movements
 */
#[Fillable([
    'branch_id',
    'register_code',
    'status',
    'opened_by',
    'opened_at',
    'opening_amount',
    'opening_notes',
    'closed_by',
    'closed_at',
    'expected_closing_amount',
    'counted_closing_amount',
    'discrepancy_amount',
    'closing_notes',
])]
class CashRegister extends BranchScopedModel
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CashRegisterStatus::class,
            'opened_at' => 'datetime',
            'opening_amount' => 'decimal:2',
            'closed_at' => 'datetime',
            'expected_closing_amount' => 'decimal:2',
            'counted_closing_amount' => 'decimal:2',
            'discrepancy_amount' => 'decimal:2',
        ];
    }

    public function isOpen(): bool
    {
        return $this->status === CashRegisterStatus::Open;
    }

    /**
     * Resolve without BranchScope so CashRegisterPolicy explicitly returns 403 Forbidden on cross-branch attempts.
     *
     * @param  mixed  $value
     * @param  string|null  $field
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return static::query()
            ->withoutBranchScope()
            ->where($field ?? $this->getRouteKeyName(), $value)
            ->first();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @return HasMany<CashMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }
}
