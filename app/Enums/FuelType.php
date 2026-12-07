<?php

declare(strict_types=1);

namespace App\Enums;

enum FuelType: string
{
    case Gasoline = 'gasoline';
    case Lpg = 'lpg';
    case Cng = 'cng';
    case DualLpg = 'dual_lpg';
    case DualCng = 'dual_cng';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $fuel): string => $fuel->value,
            self::cases(),
        );
    }
}
