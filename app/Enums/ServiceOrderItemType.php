<?php

declare(strict_types=1);

namespace App\Enums;

enum ServiceOrderItemType: string
{
    case PartStock = 'part_stock';
    case Labor = 'labor';
    case PartExternal = 'part_external';
    case ClientSupplied = 'client_supplied';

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

    public function requiresStockReservation(): bool
    {
        return $this === self::PartStock;
    }

    public function isPartForHistory(): bool
    {
        return match ($this) {
            self::PartStock, self::PartExternal, self::ClientSupplied => true,
            self::Labor => false,
        };
    }
}
