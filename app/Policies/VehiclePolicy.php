<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\Vehicle;

final class VehiclePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('vehicles.view');
    }

    public function view(User $user, Vehicle $vehicle): bool
    {
        return $user->is_active && $user->can('vehicles.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('vehicles.create');
    }

    public function update(User $user, Vehicle $vehicle): bool
    {
        return $user->is_active && $user->can('vehicles.update');
    }

    public function transferOwner(User $user, Vehicle $vehicle): bool
    {
        return $user->is_active && $user->can('vehicles.transfer_owner');
    }
}
