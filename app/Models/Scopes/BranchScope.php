<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Support\Branch\BranchContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * @implements Scope<Model>
 */
final class BranchScope implements Scope
{
    /**
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(BranchContext::class);

        if ($context->isGlobal()) {
            return;
        }

        if ($context->isBranchScoped() && $context->branchId() !== null) {
            $builder->where($model->qualifyColumn('branch_id'), $context->branchId());
        }
    }
}
