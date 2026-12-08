<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ServiceOrderStatus;
use App\Exceptions\ServiceOrderException;
use Database\Factories\ServiceOrderStatusLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Strictly immutable branch-isolated status transition audit log for ServiceOrder (CA-06-01 / R-BR-01).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $service_order_id
 * @property ServiceOrderStatus|null $from_status
 * @property ServiceOrderStatus $to_status
 * @property string|null $reason
 * @property int $changed_by
 * @property Carbon $changed_at
 * @property Carbon|null $created_at
 * @property-read Branch $branch
 * @property-read ServiceOrder $serviceOrder
 * @property-read User $changedBy
 */
#[Fillable([
    'branch_id',
    'service_order_id',
    'from_status',
    'to_status',
    'reason',
    'changed_by',
    'changed_at',
])]
class ServiceOrderStatusLog extends BranchScopedModel
{
    /** @use HasFactory<ServiceOrderStatusLogFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::creating(static function (self $log): void {
            $parent = ServiceOrder::query()
                ->withoutBranchScope()
                ->select(['id', 'branch_id'])
                ->find($log->service_order_id);

            if ($parent instanceof ServiceOrder) {
                if (! is_numeric($log->getAttribute('branch_id'))) {
                    $log->branch_id = $parent->branch_id;
                }

                $log->assertSameBranch($parent->branch_id);
            }
        });

        static::updating(static function (): never {
            throw ServiceOrderException::immutableStatusLog();
        });

        static::deleting(static function (): never {
            throw ServiceOrderException::immutableStatusLog();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => ServiceOrderStatus::class,
            'to_status' => ServiceOrderStatus::class,
            'changed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ServiceOrder, $this>
     */
    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
