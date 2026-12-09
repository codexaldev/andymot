<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Exceptions\BranchContextException;
use App\Models\Branch;
use App\Models\Scopes\BranchScope;
use App\Support\Branch\BranchContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Enforces mandatory branch isolation on branch-scoped Eloquent models (R-BR-01 / R-BR-03).
 *
 * @property int $branch_id
 */
trait BelongsToBranch
{
    public static function bootBelongsToBranch(): void
    {
        static::addGlobalScope(new BranchScope);

        static::creating(static function (Model $model): void {
            $context = app(BranchContext::class);
            $rawBranchId = $model->getAttribute('branch_id');
            $attemptedBranchId = is_numeric($rawBranchId) ? (int) $rawBranchId : null;

            if ($context->isGlobal()) {
                if ($attemptedBranchId === null) {
                    $model->setAttribute('branch_id', $context->requireBranchId());
                }

                return;
            }

            if ($context->isBranchScoped() && $context->branchId() !== null) {
                $activeBranchId = $context->branchId();

                if ($attemptedBranchId === null) {
                    $model->setAttribute('branch_id', $activeBranchId);
                } elseif ($attemptedBranchId !== $activeBranchId) {
                    throw BranchContextException::crossBranchViolation($activeBranchId, $attemptedBranchId);
                }

                return;
            }

            if ($attemptedBranchId === null) {
                throw BranchContextException::missingBranchContext();
            }
        });

        static::updating(static function (Model $model): void {
            if ($model->isDirty('branch_id')) {
                throw BranchContextException::immutableBranchId();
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

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForBranch(Builder $query, int $branchId): Builder
    {
        return $query
            ->withoutGlobalScope(BranchScope::class)
            ->where($this->qualifyColumn('branch_id'), $branchId);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeWithoutBranchScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope(BranchScope::class);
    }

    public function assertSameBranch(int $parentBranchId): void
    {
        $rawBranchId = $this->getAttribute('branch_id');
        $currentBranchId = is_numeric($rawBranchId) ? (int) $rawBranchId : null;

        if ($currentBranchId === null || $currentBranchId !== $parentBranchId) {
            throw BranchContextException::crossBranchViolation($parentBranchId, $currentBranchId ?? 0);
        }
    }
}
