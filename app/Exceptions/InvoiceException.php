<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;

final class InvoiceException extends DomainException
{
    public static function immutableDocument(string $fullNumber): self
    {
        return new self("El comprobante emitido {$fullNumber} es inmutable y no puede modificarse ni eliminarse físicamente.");
    }

    public static function duplicateActiveOrderInvoice(string $orderCode, string $existingNumber): self
    {
        return new self("La orden {$orderCode} ya tiene un comprobante activo emitido ({$existingNumber}).");
    }

    public static function unsupportedSettlementDocumentType(string $documentType): self
    {
        return new self("El tipo de comprobante '{$documentType}' estará habilitado a partir de la Fase 09 (Facturación Electrónica SUNAT). Usa Nota de Venta interna (NV).");
    }
}
