<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

final class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->is_active && $actor->can('users.view');
    }

    public function create(User $actor): bool
    {
        return $actor->is_active && $actor->can('users.create');
    }

    public function update(User $actor, User $target): bool
    {
        if (! $actor->is_active || ! $actor->can('users.update')) {
            return false;
        }

        if ($actor->isGeneralAdmin()) {
            return true;
        }

        if ($actor->isBranchManager()) {
            if ($actor->id === $target->id) {
                return false;
            }

            if ($target->isGeneralAdmin() || $target->isBranchManager()) {
                return false;
            }

            return $actor->branch_id !== null && $target->branch_id === $actor->branch_id;
        }

        return false;
    }

    public function toggleStatus(User $actor, User $target): bool
    {
        if (! $actor->can('users.toggle_status')) {
            return false;
        }

        return $this->update($actor, $target);
    }
}
