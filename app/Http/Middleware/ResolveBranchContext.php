<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\BranchContextMode;
use App\Models\Branch;
use App\Models\User;
use App\Support\Branch\BranchContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class ResolveBranchContext
{
    public const string SESSION_MODE_KEY = 'branch_context.mode';

    public const string SESSION_BRANCH_ID_KEY = 'branch_context.branch_id';

    public function __construct(
        private BranchContext $branchContext,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            $this->branchContext->reset();

            return $next($request);
        }

        // Fixed branch assignment overrides any session context.
        if ($user->branch_id !== null) {
            $assignedBranch = Branch::query()
                ->whereKey($user->branch_id)
                ->where('is_active', true)
                ->first();

            if ($assignedBranch instanceof Branch) {
                $this->branchContext->setBranch($assignedBranch);
            } else {
                $this->branchContext->reset();
            }

            return $next($request);
        }

        $sessionMode = $request->session()->get(self::SESSION_MODE_KEY);
        $sessionBranchId = $request->session()->get(self::SESSION_BRANCH_ID_KEY);

        if ($user->isGeneralAdmin() || $user->isGlobalAccountant()) {
            $this->resolveForMultiBranchUser($request, $sessionMode, $sessionBranchId);

            return $next($request);
        }

        $this->branchContext->reset();

        return $next($request);
    }

    private function resolveForMultiBranchUser(Request $request, mixed $sessionMode, mixed $sessionBranchId): void
    {
        if (in_array($sessionMode, [BranchContextMode::All->value, 'global_operational', 'global_fiscal'], true)) {
            $this->branchContext->setAll();

            return;
        }

        if ($sessionMode === BranchContextMode::Branch->value && is_numeric($sessionBranchId)) {
            $branch = Branch::query()
                ->whereKey((int) $sessionBranchId)
                ->where('is_active', true)
                ->first();

            if ($branch instanceof Branch) {
                $this->branchContext->setBranch($branch);

                return;
            }

            $request->session()->forget([self::SESSION_MODE_KEY, self::SESSION_BRANCH_ID_KEY]);
        }

        // Default to "Todo" (consolidated view with full read/write for authorized roles).
        $this->branchContext->setAll();
    }
}
