<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;
use App\Support\Branch\BranchContext;

final class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('invoices.view');
    }

    public function view(User $user, Invoice $invoice): bool
    {
        if (! $user->is_active || ! $user->can('invoices.view')) {
            return false;
        }

        if ($user->branch_id !== null) {
            return $invoice->branch_id === $user->branch_id;
        }

        $context = app(BranchContext::class);

        if ($context->isGlobal()) {
            return true;
        }

        if ($context->isBranchScoped() && $context->branchId() !== null) {
            return $invoice->branch_id === $context->branchId();
        }

        return false;
    }

    public function viewInternalCosts(User $user): bool
    {
        return $user->is_active && $user->can('costs.view');
    }
}
