<?php

declare(strict_types=1);

namespace App\Enums;

enum PriceTier: string
{
    case Normal = 'normal';
    case Preferential = 'preferential';
    case Vip = 'vip';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $tier): string => $tier->value,
            self::cases(),
        );
    }
}
