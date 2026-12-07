<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Branch;
use App\Models\User;

final class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('branches.manage');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('branches.manage');
    }

    public function update(User $user, Branch $branch): bool
    {
        return $user->is_active && $user->can('branches.manage');
    }
}
