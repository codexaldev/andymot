<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

final class PaymentCatalogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('payment_catalogs.view');
    }

    public function manage(User $user): bool
    {
        return $user->is_active && $user->can('payment_catalogs.manage');
    }
}
