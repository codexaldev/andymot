<?php

declare(strict_types=1);

namespace App\Enums;

enum StockReservationStatus: string
{
    case Active = 'active';
    case Released = 'released';
    case Committed = 'committed';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $status): string => $status->value,
            self::cases(),
        );
    }
}
