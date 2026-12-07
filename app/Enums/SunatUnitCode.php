<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * SUNAT Catalog 03 unit codes used across physical spare parts and workshop services (R-TAX-05 / CA-04-04).
 */
enum SunatUnitCode: string
{
    case Niu = 'NIU';
    case Ltr = 'LTR';
    case Kgm = 'KGM';
    case Mtr = 'MTR';
    case Zz = 'ZZ';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $code): string => $code->value,
            self::cases(),
        );
    }

    /**
     * @return list<self>
     */
    public static function productCases(): array
    {
        return [self::Niu, self::Ltr, self::Kgm, self::Mtr];
    }

    /**
     * @return list<string>
     */
    public static function productValues(): array
    {
        return array_map(
            static fn (self $code): string => $code->value,
            self::productCases(),
        );
    }

    /**
     * @return list<string>
     */
    public static function serviceValues(): array
    {
        return [self::Zz->value];
    }

    public function isForProduct(): bool
    {
        return $this !== self::Zz;
    }

    public function isForService(): bool
    {
        return $this === self::Zz;
    }
}
