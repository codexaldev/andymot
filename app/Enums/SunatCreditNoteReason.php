<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * SUNAT Catalog 09 — Credit Note Reason Codes.
 */
enum SunatCreditNoteReason: string
{
    case OperationAnnulment = '01';
    case RucErrorAnnulment = '02';
    case DescriptionCorrection = '03';
    case GlobalDiscount = '04';
    case ItemDiscount = '05';
    case FullReturn = '06';
    case PartialItemReturn = '07';
    case Bonus = '08';
    case ValueDecrease = '09';
    case OtherConcepts = '10';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::OperationAnnulment => '01 — Anulación de la operación',
            self::RucErrorAnnulment => '02 — Anulación por error en el RUC',
            self::DescriptionCorrection => '03 — Corrección por error en la descripción',
            self::GlobalDiscount => '04 — Descuento global',
            self::ItemDiscount => '05 — Descuento por ítem',
            self::FullReturn => '06 — Devolución total',
            self::PartialItemReturn => '07 — Devolución por ítem',
            self::Bonus => '08 — Bonificación',
            self::ValueDecrease => '09 — Disminución en el valor',
            self::OtherConcepts => '10 — Otros conceptos',
        };
    }

    public function restoresInventory(): bool
    {
        return in_array($this, [
            self::OperationAnnulment,
            self::FullReturn,
            self::PartialItemReturn,
        ], true);
    }
}
