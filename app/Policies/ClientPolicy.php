<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Client;
use App\Models\User;

final class ClientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('clients.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('clients.create');
    }

    public function update(User $user, Client $client): bool
    {
        return $user->is_active && $user->can('clients.update') && ! $client->is_anonymized;
    }

    public function anonymize(User $user, Client $client): bool
    {
        return $user->is_active && $user->can('clients.anonymize') && ! $client->is_anonymized;
    }
}
