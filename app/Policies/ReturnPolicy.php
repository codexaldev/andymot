<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;
use App\Support\Branch\BranchContext;

final class ReturnPolicy
{
    public function createForInvoice(User $user, Invoice $invoice): bool
    {
        if (! $user->is_active || ! $user->can('returns.create')) {
            return false;
        }

        if ($user->branch_id !== null) {
            return $invoice->branch_id === $user->branch_id;
        }

        $context = app(BranchContext::class);

        if ($context->isGlobal()) {
            return true;
        }

        return $context->isBranchScoped() && $context->branchId() === $invoice->branch_id;
    }
}
