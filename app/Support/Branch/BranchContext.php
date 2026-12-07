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

    public function setGlobalOperational(): void
    {
        $this->mode = BranchContextMode::GlobalOperational;
        $this->branchId = null;
        $this->branch = null;
        $this->resolved = true;
    }

    public function setGlobalFiscal(): void
    {
        $this->mode = BranchContextMode::GlobalFiscal;
        $this->branchId = null;
        $this->branch = null;
        $this->resolved = true;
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
        return $this->resolved && $this->mode === BranchContextMode::GlobalOperational;
    }

    public function isGlobalFiscal(): bool
    {
        return $this->resolved && $this->mode === BranchContextMode::GlobalFiscal;
    }

    public function isBranchScoped(): bool
    {
        return $this->resolved && $this->mode === BranchContextMode::Branch && $this->branchId !== null;
    }

    public function requireBranchId(): int
    {
        if (! $this->isBranchScoped() || $this->branchId === null) {
            throw BranchContextException::missingBranchContext();
        }

        return $this->branchId;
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
     * Executes a callback under Global Operational read-only context.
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

        $this->setGlobalOperational();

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
