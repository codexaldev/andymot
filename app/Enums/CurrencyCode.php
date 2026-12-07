<?php

declare(strict_types=1);

namespace App\Enums;

enum CurrencyCode: string
{
    case Pen = 'PEN';
    case Usd = 'USD';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $currency): string => $currency->value,
            self::cases(),
        );
    }

    public function symbol(): string
    {
        return match ($this) {
            self::Pen => 'S/',
            self::Usd => '$',
        };
    }
}
