<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentDirection: string
{
    case In = 'in';
    case Out = 'out';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $direction): string => $direction->value,
            self::cases(),
        );
    }
}
