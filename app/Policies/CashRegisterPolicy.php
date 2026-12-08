<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CashRegister;
use App\Models\User;
use App\Support\Branch\BranchContext;

final class CashRegisterPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('cash_registers.view');
    }

    public function view(User $user, CashRegister $cashRegister): bool
    {
        if (! $user->is_active || ! $user->can('cash_registers.view')) {
            return false;
        }

        return $this->canAccessBranch($user, $cashRegister->branch_id, allowGlobal: true);
    }

    public function open(User $user): bool
    {
        return $user->is_active
            && $user->can('cash_registers.open')
            && app(BranchContext::class)->isBranchScoped();
    }

    public function recordMovement(User $user, CashRegister $cashRegister): bool
    {
        if (! $user->is_active || ! $user->can('cash_registers.manage_movements')) {
            return false;
        }

        return $this->canAccessBranch($user, $cashRegister->branch_id, allowGlobal: false);
    }

    public function close(User $user, CashRegister $cashRegister): bool
    {
        if (! $user->is_active || ! $user->can('cash_registers.close')) {
            return false;
        }

        return $this->canAccessBranch($user, $cashRegister->branch_id, allowGlobal: false);
    }

    private function canAccessBranch(User $user, int $branchId, bool $allowGlobal): bool
    {
        if ($user->branch_id !== null) {
            return $branchId === $user->branch_id;
        }

        $context = app(BranchContext::class);

        if ($allowGlobal && $context->isGlobal()) {
            return true;
        }

        if ($context->isBranchScoped() && $context->branchId() !== null) {
            return $branchId === $context->branchId();
        }

        return false;
    }
}
