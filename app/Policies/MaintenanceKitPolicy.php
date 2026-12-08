<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\MaintenanceKit;
use App\Models\User;

final class MaintenanceKitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('maintenance_kits.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('maintenance_kits.manage');
    }

    public function update(User $user, MaintenanceKit $kit): bool
    {
        return $user->is_active && $user->can('maintenance_kits.manage');
    }
}
