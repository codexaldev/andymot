<?php

declare(strict_types=1);

namespace App\Enums;

enum ServiceCategory: string
{
    case Maintenance = 'maintenance';
    case Engine = 'engine';
    case Electrical = 'electrical';
    case Bodywork = 'bodywork';
    case BrakesSuspension = 'brakes_suspension';
    case ConversionGas = 'conversion_gas';
    case Diagnostic = 'diagnostic';
    case General = 'general';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $category): string => $category->value,
            self::cases(),
        );
    }
}
