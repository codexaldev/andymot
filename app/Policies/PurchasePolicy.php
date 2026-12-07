<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Purchase;
use App\Models\User;

final class PurchasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('purchases.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('purchases.create');
    }

    public function returnItem(User $user, Purchase $purchase): bool
    {
        if (! $user->is_active || ! $user->can('purchases.create')) {
            return false;
        }

        if ($user->branch_id !== null && $purchase->branch_id !== $user->branch_id) {
            return false;
        }

        return true;
    }
}
