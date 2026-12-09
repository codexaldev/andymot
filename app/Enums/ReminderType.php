<?php

declare(strict_types=1);

namespace App\Enums;

enum ReminderType: string
{
    case OneMonth = '1_month';
    case ThreeMonths = '3_months';
    case SixMonths = '6_months';
    case Mileage = 'mileage';
    case Custom = 'custom';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $type): string => $type->value,
            self::cases(),
        );
    }
}
