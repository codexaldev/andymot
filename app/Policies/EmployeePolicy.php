<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;

final class EmployeePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('employees.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('employees.manage');
    }

    public function update(User $user, Employee $employee): bool
    {
        if (! $user->is_active || ! $user->can('employees.manage')) {
            return false;
        }

        if ($user->branch_id !== null && $employee->branch_id !== $user->branch_id) {
            return false;
        }

        return true;
    }

    public function viewCompensation(User $user): bool
    {
        return $user->is_active && ($user->can('employees.manage') || $user->can('costs.view'));
    }
}
