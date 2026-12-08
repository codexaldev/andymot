<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;

final class PaymentException extends DomainException
{
    public static function immutablePayment(string $paymentCode): self
    {
        return new self("El pago {$paymentCode} es inmutable y no puede editarse ni eliminarse físicamente. Solo admite anulación con motivo.");
    }

    public static function immutableAllocation(int $allocationId): self
    {
        return new self("La imputación de pago #{$allocationId} es inmutable y no puede editarse ni eliminarse físicamente.");
    }

    public static function alreadyVoided(string $paymentCode): self
    {
        return new self("El pago {$paymentCode} ya se encuentra anulado.");
    }

    public static function crossBranchAllocation(): self
    {
        return new self('No se permite imputar pagos entre comprobantes o compras de distintas sucursales.');
    }
}
