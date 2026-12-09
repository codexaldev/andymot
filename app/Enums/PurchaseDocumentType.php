<?php

declare(strict_types=1);

namespace App\Enums;

enum PurchaseDocumentType: string
{
    case Factura = 'factura';
    case Boleta = 'boleta';
    case InternalReceipt = 'internal_receipt';
    case CreditNote = 'credit_note';
    case DebitNote = 'debit_note';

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

    /**
     * Under Peruvian SUNAT rules, Facturas, Debit Notes, and Credit Notes linked to Facturas
     * affect IGV tax credit when the company regime discriminates IGV (not NRUS).
     */
    public function supportsTaxCredit(): bool
    {
        return match ($this) {
            self::Factura, self::DebitNote, self::CreditNote => true,
            default => false,
        };
    }
}
