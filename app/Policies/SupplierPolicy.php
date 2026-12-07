<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;

final class SupplierPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('suppliers.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('suppliers.manage');
    }

    public function update(User $user, Supplier $supplier): bool
    {
        return $user->is_active && $user->can('suppliers.manage');
    }
}
