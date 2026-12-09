<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;
use App\Support\Branch\BranchContext;

final class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('payments.view');
    }

    public function view(User $user, Payment $payment): bool
    {
        if (! $user->is_active || ! $user->can('payments.view')) {
            return false;
        }

        return $this->canAccessBranch($user, $payment->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->can('payments.create')
            && app(BranchContext::class)->isResolved();
    }

    public function allocate(User $user, Payment $payment): bool
    {
        if (! $user->is_active || ! $user->can('payments.create')) {
            return false;
        }

        return $this->canAccessBranch($user, $payment->branch_id);
    }

    public function void(User $user, Payment $payment): bool
    {
        if (! $user->is_active || ! $user->can('payments.void')) {
            return false;
        }

        return $this->canAccessBranch($user, $payment->branch_id);
    }

    private function canAccessBranch(User $user, int $branchId): bool
    {
        if ($user->branch_id !== null) {
            return $branchId === $user->branch_id;
        }

        $context = app(BranchContext::class);

        if ($context->isGlobal()) {
            return true;
        }

        if ($context->isBranchScoped() && $context->branchId() !== null) {
            return $branchId === $context->branchId();
        }

        return false;
    }
}
