<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * IGV tax affectation aligned with SUNAT Catalog 07 (R-TAX-05 / CA-04-04).
 */
enum TaxAffectation: string
{
    case Taxed = 'taxed';
    case Exempt = 'exempt';
    case Unaffected = 'unaffected';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $affectation): string => $affectation->value,
            self::cases(),
        );
    }

    /**
     * SUNAT Catalog 07 code (10 = Gravado Oneroso, 20 = Exonerado, 30 = Inafecto).
     */
    public function sunatCatalog07Code(): string
    {
        return match ($this) {
            self::Taxed => '10',
            self::Exempt => '20',
            self::Unaffected => '30',
        };
    }
}
