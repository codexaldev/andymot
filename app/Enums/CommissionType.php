<?php

declare(strict_types=1);

namespace App\Enums;

enum CommissionType: string
{
    case PercentageLabor = 'percentage_labor';
    case FixedPerService = 'fixed_per_service';
    case None = 'none';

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
