<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\BranchStock;
use App\Models\User;

final class InventoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('inventory.view');
    }

    public function adjust(User $user): bool
    {
        return $user->is_active && $user->can('inventory.adjust');
    }

    public function updateStockSettings(User $user, BranchStock $stock): bool
    {
        if (! $user->is_active || ! $user->can('inventory.adjust')) {
            return false;
        }

        if ($user->branch_id !== null && $stock->branch_id !== $user->branch_id) {
            return false;
        }

        return true;
    }

    public function closePeriod(User $user): bool
    {
        return $user->is_active && $user->can('inventory.close_period');
    }

    public function viewCosts(User $user): bool
    {
        return $user->is_active && $user->can('costs.view');
    }
}
