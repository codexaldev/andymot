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

        // Fixed branch assignment overrides any session context (R-BR-03).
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

        if ($user->isGeneralAdmin()) {
            $this->resolveForGeneralAdmin($request, $sessionMode, $sessionBranchId);

            return $next($request);
        }

        if ($user->isGlobalAccountant()) {
            $this->resolveForGlobalAccountant($request, $sessionMode, $sessionBranchId);

            return $next($request);
        }

        $this->branchContext->reset();

        return $next($request);
    }

    private function resolveForGeneralAdmin(Request $request, mixed $sessionMode, mixed $sessionBranchId): void
    {
        if ($sessionMode === BranchContextMode::GlobalOperational->value) {
            $this->branchContext->setGlobalOperational();

            return;
        }

        if ($sessionMode === BranchContextMode::GlobalFiscal->value) {
            $this->branchContext->setGlobalFiscal();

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

            // Selected branch was deactivated; clear stale selection and fall back safely.
            $request->session()->forget([self::SESSION_MODE_KEY, self::SESSION_BRANCH_ID_KEY]);
        }

        $defaultBranch = Branch::query()
            ->where('is_active', true)
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->first();

        if ($defaultBranch instanceof Branch) {
            $this->branchContext->setBranch($defaultBranch);

            return;
        }

        $this->branchContext->setGlobalOperational();
    }

    private function resolveForGlobalAccountant(Request $request, mixed $sessionMode, mixed $sessionBranchId): void
    {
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

        $this->branchContext->setGlobalFiscal();
    }
}
