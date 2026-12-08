<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;

final class ElectronicInvoicingException extends DomainException
{
    public static function immutableLegalRecord(string $entity): self
    {
        return new self("El registro electrónico legal ({$entity}) no puede eliminarse físicamente (retención legal SUNAT 5+ años).");
    }

    public static function providerNotConfigured(string $provider): self
    {
        return new self("El proveedor de facturación electrónica '{$provider}' no está configurado correctamente.");
    }

    public static function voidDeadlineExceeded(int $days, string $fullNumber): self
    {
        return new self("El comprobante {$fullNumber} superó el plazo máximo de baja ({$days} días calendario). Debes emitir una Nota de Crédito electrónica.");
    }
}
