<?php

declare(strict_types=1);

namespace App\Enums;

enum MechanicSpecialty: string
{
    case Engine = 'engine';
    case Electrical = 'electrical';
    case Bodywork = 'bodywork';
    case General = 'general';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $specialty): string => $specialty->value,
            self::cases(),
        );
    }
}
