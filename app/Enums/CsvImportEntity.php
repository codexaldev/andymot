<?php

declare(strict_types=1);

namespace App\Enums;

enum CsvImportEntity: string
{
    case Clients = 'clients';
    case Vehicles = 'vehicles';
    case Products = 'products';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $entity): string => $entity->value,
            self::cases(),
        );
    }
}
