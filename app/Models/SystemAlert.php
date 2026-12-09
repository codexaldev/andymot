<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AlertCategory;
use App\Enums\AlertSeverity;
use App\Enums\AlertStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Branch-isolated operational, stock, fiscal, and cash system alert (R-BR-01 / R-TECH-05).
 *
 * @property int $id
 * @property int $branch_id
 * @property string $alert_key
 * @property AlertCategory $category
 * @property AlertSeverity $severity
 * @property string $title
 * @property string $message
 * @property string|null $reference_type
 * @property int|null $reference_id
 * @property string|null $action_url
 * @property AlertStatus $status
 * @property CarbonInterface $detected_at
 * @property int|null $acknowledged_by
 * @property CarbonInterface|null $acknowledged_at
 * @property CarbonInterface|null $resolved_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Branch $branch
 * @property-read User|null $acknowledger
 */
#[Fillable([
    'branch_id',
    'alert_key',
    'category',
    'severity',
    'title',
    'message',
    'reference_type',
    'reference_id',
    'action_url',
    'status',
    'detected_at',
    'acknowledged_by',
    'acknowledged_at',
    'resolved_at',
])]
class SystemAlert extends BranchScopedModel
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => AlertCategory::class,
            'severity' => AlertSeverity::class,
            'status' => AlertStatus::class,
            'reference_id' => 'integer',
            'detected_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }
}
