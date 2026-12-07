<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Branch\BranchContext;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * @property int $id
 * @property string|null $log_name
 * @property string $description
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string|null $event
 * @property string|null $causer_type
 * @property int|null $causer_id
 * @property int|null $branch_id
 * @property Collection<string, mixed>|null $properties
 * @property string|null $batch_uuid
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Branch|null $branch
 */
class ActivityLog extends Activity
{
    protected static function booted(): void
    {
        static::creating(static function (self $activity): void {
            if ($activity->branch_id !== null) {
                return;
            }

            $context = app(BranchContext::class);

            if ($context->isBranchScoped() && $context->branchId() !== null) {
                $activity->branch_id = $context->branchId();
            }
        });
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
