<?php

declare(strict_types=1);

namespace App\Support\Cache;

use App\Support\Branch\BranchContext;
use Closure;
use DateInterval;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * Branch-prefixed cache helper guaranteeing keys follow `branch:{id}:{suffix}` (R-BR-03).
 */
final readonly class BranchCache
{
    public function __construct(
        private BranchContext $branchContext,
    ) {}

    public function key(int $branchId, string $suffix): string
    {
        if ($branchId <= 0) {
            throw new InvalidArgumentException('Branch ID must be a positive integer for cache keys.');
        }

        $cleanSuffix = ltrim(trim($suffix), ':');

        if ($cleanSuffix === '') {
            throw new InvalidArgumentException('Cache key suffix cannot be empty.');
        }

        return "branch:{$branchId}:{$cleanSuffix}";
    }

    public function keyForCurrentBranch(string $suffix): string
    {
        return $this->key($this->branchContext->requireBranchId(), $suffix);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function remember(
        int $branchId,
        string $suffix,
        DateTimeInterface|DateInterval|int $ttl,
        Closure $callback,
    ): mixed {
        return Cache::remember($this->key($branchId, $suffix), $ttl, $callback);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function rememberCurrent(
        string $suffix,
        DateTimeInterface|DateInterval|int $ttl,
        Closure $callback,
    ): mixed {
        return $this->remember($this->branchContext->requireBranchId(), $suffix, $ttl, $callback);
    }

    public function put(
        int $branchId,
        string $suffix,
        mixed $value,
        DateTimeInterface|DateInterval|int|null $ttl = null,
    ): bool {
        return Cache::put($this->key($branchId, $suffix), $value, $ttl);
    }

    public function get(int $branchId, string $suffix, mixed $default = null): mixed
    {
        return Cache::get($this->key($branchId, $suffix), $default);
    }

    public function forget(int $branchId, string $suffix): bool
    {
        return Cache::forget($this->key($branchId, $suffix));
    }
}
