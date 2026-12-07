<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Service;
use App\Models\User;

final class ServicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('services.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('services.manage');
    }

    public function update(User $user, Service $service): bool
    {
        return $user->is_active && $user->can('services.manage');
    }

    public function manageBranchPrice(User $user): bool
    {
        return $user->is_active && $user->can('branch_prices.manage');
    }
}
