<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TaxRate;
use App\Models\User;

final class TaxRatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('tax_rates.manage');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('tax_rates.manage');
    }

    public function update(User $user, TaxRate $taxRate): bool
    {
        return $user->is_active && $user->can('tax_rates.manage');
    }
}
