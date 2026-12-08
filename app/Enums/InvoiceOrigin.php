<?php

declare(strict_types=1);

namespace App\Enums;

enum InvoiceOrigin: string
{
    case Workshop = 'workshop';
    case Pos = 'pos';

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
