<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentCondition: string
{
    case Cash = 'cash';
    case Credit = 'credit';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $condition): string => $condition->value,
            self::cases(),
        );
    }
}
