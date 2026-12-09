<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

final class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('products.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('products.manage');
    }

    public function update(User $user, Product $product): bool
    {
        return $user->is_active && $user->can('products.manage');
    }

    public function managePrices(User $user): bool
    {
        return $user->is_active && $user->isGeneralAdmin();
    }

    public function manageBranchPrice(User $user): bool
    {
        return $user->is_active && $user->can('branch_prices.manage');
    }

    public function viewCosts(User $user): bool
    {
        return $user->is_active && $user->can('costs.view');
    }
}
