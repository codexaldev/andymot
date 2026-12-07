<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\DocumentSeriesType;
use RuntimeException;

final class DocumentNumberException extends RuntimeException
{
    public static function blockedByNrus(DocumentSeriesType $documentType): self
    {
        return new self(
            "El régimen tributario NRUS bloquea la emisión de comprobantes de tipo {$documentType->value} (Facturas y notas asociadas).",
        );
    }

    public static function missingActiveSeries(int $branchId, DocumentSeriesType $documentType, ?string $seriesCode = null): self
    {
        $seriesHint = $seriesCode !== null ? " ({$seriesCode})" : '';

        return new self(
            "No existe una serie documental activa{$seriesHint} para el tipo {$documentType->value} en la sucursal #{$branchId}.",
        );
    }
}
