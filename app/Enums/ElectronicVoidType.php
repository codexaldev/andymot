<?php

declare(strict_types=1);

namespace App\Enums;

enum ElectronicVoidType: string
{
    case CommunicationVoidFactura = 'communication_void_factura';
    case DailySummaryVoidBoleta = 'daily_summary_void_boleta';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }

    public function batchPrefix(): string
    {
        return match ($this) {
            self::CommunicationVoidFactura => 'RA',
            self::DailySummaryVoidBoleta => 'RC',
        };
    }
}
