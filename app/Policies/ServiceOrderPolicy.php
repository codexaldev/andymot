<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ServiceOrder;
use App\Models\User;
use App\Support\Branch\BranchContext;

final class ServiceOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('service_orders.view');
    }

    public function view(User $user, ServiceOrder $serviceOrder): bool
    {
        if (! $user->is_active || ! $user->can('service_orders.view')) {
            return false;
        }

        return $this->matchesBranchScope($user, $serviceOrder, allowGlobalRead: true);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('service_orders.create');
    }

    public function update(User $user, ServiceOrder $serviceOrder): bool
    {
        if (! $user->is_active || ! $user->can('service_orders.update')) {
            return false;
        }

        return $this->matchesBranchScope($user, $serviceOrder, allowGlobalRead: false);
    }

    public function transition(User $user, ServiceOrder $serviceOrder): bool
    {
        if (! $user->is_active || ! $user->can('service_orders.transition')) {
            return false;
        }

        return $this->matchesBranchScope($user, $serviceOrder, allowGlobalRead: false);
    }

    public function cancel(User $user, ServiceOrder $serviceOrder): bool
    {
        if (! $user->is_active || ! $user->can('service_orders.cancel')) {
            return false;
        }

        return $this->matchesBranchScope($user, $serviceOrder, allowGlobalRead: false);
    }

    public function settle(User $user, ServiceOrder $serviceOrder): bool
    {
        if (! $user->is_active || ! $user->can('service_orders.settle')) {
            return false;
        }

        return $this->matchesBranchScope($user, $serviceOrder, allowGlobalRead: false);
    }

    private function matchesBranchScope(User $user, ServiceOrder $serviceOrder, bool $allowGlobalRead): bool
    {
        if ($user->branch_id !== null) {
            return $serviceOrder->branch_id === $user->branch_id;
        }

        $context = app(BranchContext::class);

        if ($context->isGlobal()) {
            return $allowGlobalRead;
        }

        if ($context->isBranchScoped() && $context->branchId() !== null) {
            return $serviceOrder->branch_id === $context->branchId();
        }

        return false;
    }
}
