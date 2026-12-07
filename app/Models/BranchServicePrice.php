<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\BranchServicePriceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Optional branch-level price override for a shared catalog service (R-BR-01 / CA-04-03).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $service_id
 * @property string $price
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Branch $branch
 * @property-read Service $service
 * @property-read User|null $updater
 */
#[Fillable([
    'branch_id',
    'service_id',
    'price',
    'updated_by',
])]
class BranchServicePrice extends BranchScopedModel
{
    /** @use HasFactory<BranchServicePriceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
