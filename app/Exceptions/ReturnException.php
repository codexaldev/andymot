<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;

final class ReturnException extends DomainException
{
    public static function electronicRequiresCreditNote(string $fullNumber): self
    {
        return new self("El comprobante electrónico {$fullNumber} requiere una Nota de Crédito SUNAT (Fase 09) y no admite devolución interna directa.");
    }

    public static function immutableReturn(string $code): self
    {
        return new self("La devolución {$code} es inmutable y no puede editarse ni eliminarse.");
    }
}
