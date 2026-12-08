<?php

declare(strict_types=1);

namespace App\Enums;

enum ServiceOrderServiceType: string
{
    case Preventive = 'preventive';
    case Corrective = 'corrective';
    case Warranty = 'warranty';
    case Insurance = 'insurance';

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
