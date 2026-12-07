<?php

declare(strict_types=1);

namespace App\Enums;

enum ProductOrigin: string
{
    case Original = 'original';
    case Alternative = 'alternative';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $origin): string => $origin->value,
            self::cases(),
        );
    }
}
