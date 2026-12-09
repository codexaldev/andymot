<?php

declare(strict_types=1);

namespace App\Support\Branch;

use App\Enums\BranchContextMode;
use App\Exceptions\BranchContextException;
use App\Models\Branch;

/**
 * Holds the active branch execution context for the current HTTP request, Job, or Artisan command.
 *
 * Strictly distinct from `User::$branch_id` (R-BR-03).
 * In `All` ("Todo") mode, users with multi-branch access can read consolidated data AND create/modify
 * records (resolving explicit branch_id from form input or falling back to main active branch).
 */
final class BranchContext
{
    private BranchContextMode $mode = BranchContextMode::Branch;

    private ?int $branchId = null;

    private ?Branch $branch = null;

    private bool $resolved = false;

    public function setBranch(Branch $branch): void
    {
        $this->mode = BranchContextMode::Branch;
        $this->branchId = $branch->id;
        $this->branch = $branch;
        $this->resolved = true;
    }

    public function setBranchId(int $branchId): void
    {
        $this->mode = BranchContextMode::Branch;
        $this->branchId = $branchId;
        $this->branch = null;
        $this->resolved = true;
    }

    public function setAll(): void
    {
        $this->mode = BranchContextMode::All;
        $this->branchId = null;
        $this->branch = null;
        $this->resolved = true;
    }

    public function setGlobalOperational(): void
    {
        $this->setAll();
    }

    public function setGlobalFiscal(): void
    {
        $this->setAll();
    }

    public function reset(): void
    {
        $this->mode = BranchContextMode::Branch;
        $this->branchId = null;
        $this->branch = null;
        $this->resolved = false;
    }

    public function isResolved(): bool
    {
        return $this->resolved;
    }

    public function mode(): BranchContextMode
    {
        return $this->mode;
    }

    public function branchId(): ?int
    {
        return $this->branchId;
    }

    public function branch(): ?Branch
    {
        if ($this->branch instanceof Branch) {
            return $this->branch;
        }

        if ($this->branchId === null) {
            return null;
        }

        $this->branch = Branch::query()->find($this->branchId);

        return $this->branch;
    }

    public function isGlobal(): bool
    {
        return $this->resolved && $this->mode->isGlobal();
    }

    public function isGlobalOperational(): bool
    {
        return $this->isGlobal();
    }

    public function isGlobalFiscal(): bool
    {
        return $this->isGlobal();
    }

    public function isBranchScoped(): bool
    {
        return $this->resolved && $this->mode === BranchContextMode::Branch && $this->branchId !== null;
    }

    /**
     * Resolves a concrete branch_id for creation operations:
     * - Returns explicit branch_id if provided.
     * - Returns active branch_id when branch-scoped.
     * - In `All` ("Todo") mode, checks validated `branch_id` in current HTTP request, or falls back to the main active branch.
     */
    public function requireBranchId(?int $explicitBranchId = null): int
    {
        if ($explicitBranchId !== null && $explicitBranchId > 0) {
            return $explicitBranchId;
        }

        if ($this->isBranchScoped() && $this->branchId !== null) {
            return $this->branchId;
        }

        if ($this->isGlobal()) {
            $requested = app()->bound('request') ? request()->input('branch_id') : null;
            if (is_numeric($requested) && (int) $requested > 0) {
                $exists = Branch::query()
                    ->whereKey((int) $requested)
                    ->where('is_active', true)
                    ->exists();

                if ($exists) {
                    return (int) $requested;
                }
            }

            $mainBranchId = $this->defaultBranchId();
            if ($mainBranchId !== null) {
                return $mainBranchId;
            }
        }

        throw BranchContextException::missingBranchContext();
    }

    public function defaultBranchId(): ?int
    {
        if ($this->isBranchScoped() && $this->branchId !== null) {
            return $this->branchId;
        }

        $id = Branch::query()
            ->where('is_active', true)
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->value('id');

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * Executes a callback bound to an explicit branch_id (mandatory pattern for Jobs & Artisan commands per R-BR-03).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runForBranch(int $branchId, callable $callback): mixed
    {
        $previousMode = $this->mode;
        $previousBranchId = $this->branchId;
        $previousBranch = $this->branch;
        $previousResolved = $this->resolved;

        $this->setBranchId($branchId);

        try {
            return $callback();
        } finally {
            $this->mode = $previousMode;
            $this->branchId = $previousBranchId;
            $this->branch = $previousBranch;
            $this->resolved = $previousResolved;
        }
    }

    /**
     * Executes a callback under consolidated "Todo" context.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runGlobalOperational(callable $callback): mixed
    {
        $previousMode = $this->mode;
        $previousBranchId = $this->branchId;
        $previousBranch = $this->branch;
        $previousResolved = $this->resolved;

        $this->setAll();

        try {
            return $callback();
        } finally {
            $this->mode = $previousMode;
            $this->branchId = $previousBranchId;
            $this->branch = $previousBranch;
            $this->resolved = $previousResolved;
        }
    }
}
