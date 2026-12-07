<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\InventoryClosureFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Branch-isolated monthly inventory closure preventing retroactive movements (R-BR-01).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $year
 * @property int $month
 * @property Carbon $closed_through_date
 * @property int $closed_by
 * @property Carbon $closed_at
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Branch $branch
 * @property-read User $closer
 */
#[Fillable([
    'branch_id',
    'year',
    'month',
    'closed_through_date',
    'closed_by',
    'closed_at',
    'notes',
])]
class InventoryClosure extends BranchScopedModel
{
    /** @use HasFactory<InventoryClosureFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'closed_through_date' => 'date',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
