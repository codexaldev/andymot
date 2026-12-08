<?php

declare(strict_types=1);

namespace App\Enums;

enum YapeAccountProvider: string
{
    case Yape = 'yape';
    case Plin = 'plin';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $provider): string => $provider->value,
            self::cases(),
        );
    }
}
