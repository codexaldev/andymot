<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when an optimistic lock_version check fails on a ServiceOrder mutation (CA-06-01 -> HTTP 409 Conflict).
 */
final class ServiceOrderConflictException extends RuntimeException
{
    public function __construct(
        public readonly int $expectedVersion,
        public readonly int $currentVersion,
        string $message = 'La orden de servicio fue modificada por otro usuario. Recarga la información antes de guardar.',
    ) {
        parent::__construct($message);
    }

    public static function staleVersion(int $expectedVersion, int $currentVersion): self
    {
        return new self($expectedVersion, $currentVersion);
    }
}
