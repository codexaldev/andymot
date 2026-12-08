<?php

declare(strict_types=1);

namespace App\Enums;

enum InspectionItemStatus: string
{
    case Ok = 'ok';
    case Damaged = 'damaged';
    case Missing = 'missing';
    case NotApplicable = 'not_applicable';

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
