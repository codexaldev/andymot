<?php

declare(strict_types=1);

namespace App\Enums;

enum ServiceOrderPayerType: string
{
    case Client = 'client';
    case WorkshopWarranty = 'workshop_warranty';
    case BrandWarranty = 'brand_warranty';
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
