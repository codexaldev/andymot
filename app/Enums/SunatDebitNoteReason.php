<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * SUNAT Catalog 10 — Debit Note Reason Codes.
 */
enum SunatDebitNoteReason: string
{
    case LatePaymentInterest = '01';
    case ValueIncrease = '02';
    case PenaltiesAndOther = '03';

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
            self::LatePaymentInterest => '01 — Intereses por mora',
            self::ValueIncrease => '02 — Aumento en el valor',
            self::PenaltiesAndOther => '03 — Penalidades / otros conceptos',
        };
    }
}
