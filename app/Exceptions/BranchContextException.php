<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class BranchContextException extends RuntimeException
{
    public static function missingBranchContext(): self
    {
        return new self('Esta operación requiere una sucursal activa seleccionada.');
    }

    public static function crossBranchViolation(int $expectedBranchId, int $attemptedBranchId): self
    {
        return new self(
            "Violación de aislamiento de sucursal: el contexto activo es {$expectedBranchId} pero se intentó operar sobre {$attemptedBranchId}.",
        );
    }

    public static function immutableBranchId(): self
    {
        return new self('No se permite reasignar el branch_id de un registro entre sucursales.');
    }
}
