<?php

declare(strict_types=1);

namespace App\Enums;

enum DocumentType: string
{
    case Dni = 'dni';
    case Ruc = 'ruc';
    case Ce = 'ce';
    case Passport = 'passport';
    case None = 'none';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return [
            self::Dni->value,
            self::Ruc->value,
            self::Ce->value,
            self::Passport->value,
        ];
    }

    /**
     * All SUNAT Catalog 06 types including generic consumer (`none` -> `0`) for Boletas <= S/ 700.00.
     *
     * @return list<string>
     */
    public static function sunatValues(): array
    {
        return array_map(
            static fn (self $type): string => $type->value,
            self::cases(),
        );
    }

    /**
     * SUNAT Catalog 06 identity document code.
     */
    public function sunatCode(): string
    {
        return match ($this) {
            self::Dni => '1',
            self::Ce => '4',
            self::Ruc => '6',
            self::Passport => '7',
            self::None => '0',
        };
    }

    public function supportsExternalLookup(): bool
    {
        return $this === self::Dni || $this === self::Ruc;
    }
}
