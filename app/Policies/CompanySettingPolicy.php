<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CompanySetting;
use App\Models\User;

final class CompanySettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('company.manage');
    }

    public function update(User $user, CompanySetting $companySetting): bool
    {
        return $user->is_active && $user->can('company.manage');
    }
}
