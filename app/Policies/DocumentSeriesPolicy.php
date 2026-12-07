<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\DocumentSeries;
use App\Models\User;

final class DocumentSeriesPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('document_series.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('document_series.manage');
    }

    public function update(User $user, DocumentSeries $documentSeries): bool
    {
        if (! $user->is_active || ! $user->can('document_series.manage')) {
            return false;
        }

        if ($user->branch_id !== null && $documentSeries->branch_id !== $user->branch_id) {
            return false;
        }

        return true;
    }
}
