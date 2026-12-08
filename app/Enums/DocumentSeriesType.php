<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Document series types separating internal workshop series from SUNAT electronic series (R-TAX-03).
 */
enum DocumentSeriesType: string
{
    case InternalSaleNote = 'internal_sale_note';
    case ServiceOrder = 'service_order';
    case Quote = 'quote';
    case Factura = 'factura';
    case Boleta = 'boleta';
    case CreditNoteFactura = 'credit_note_factura';
    case CreditNoteBoleta = 'credit_note_boleta';
    case DebitNoteFactura = 'debit_note_factura';
    case DebitNoteBoleta = 'debit_note_boleta';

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

    public function isInternal(): bool
    {
        return match ($this) {
            self::InternalSaleNote, self::ServiceOrder, self::Quote => true,
            default => false,
        };
    }

    public function isElectronicSunat(): bool
    {
        return ! $this->isInternal();
    }

    public function isCreditNote(): bool
    {
        return $this === self::CreditNoteFactura || $this === self::CreditNoteBoleta;
    }

    public function isDebitNote(): bool
    {
        return $this === self::DebitNoteFactura || $this === self::DebitNoteBoleta;
    }

    public function isNote(): bool
    {
        return $this->isCreditNote() || $this->isDebitNote();
    }

    /**
     * SUNAT Catalog 01 document type code.
     */
    public function sunatCode(): ?string
    {
        return match ($this) {
            self::Factura => '01',
            self::Boleta => '03',
            self::CreditNoteFactura, self::CreditNoteBoleta => '07',
            self::DebitNoteFactura, self::DebitNoteBoleta => '08',
            default => null,
        };
    }

    /**
     * Factura and notes modifying a Factura are blocked under Peru NRUS regime (R-TAX-01 / CA-04-02).
     */
    public function requiresFacturaEligibility(): bool
    {
        return match ($this) {
            self::Factura, self::CreditNoteFactura, self::DebitNoteFactura => true,
            default => false,
        };
    }

    /**
     * Strictly disjoint regex patterns so internal series never collide with SUNAT series (R-TAX-03).
     */
    public function seriesPattern(): string
    {
        return match ($this) {
            self::InternalSaleNote => '/^NV\d{2}$/',
            self::ServiceOrder => '/^OS\d{2}$/',
            self::Quote => '/^COT\d{2}$/',
            self::Factura => '/^F(?!C|D)[A-Z0-9]{3}$/',
            self::Boleta => '/^B(?!C|D)[A-Z0-9]{3}$/',
            self::CreditNoteFactura => '/^FC[A-Z0-9]{2}$/',
            self::CreditNoteBoleta => '/^BC[A-Z0-9]{2}$/',
            self::DebitNoteFactura => '/^FD[A-Z0-9]{2}$/',
            self::DebitNoteBoleta => '/^BD[A-Z0-9]{2}$/',
        };
    }

    public function formatHint(): string
    {
        return match ($this) {
            self::InternalSaleNote => 'NV01 (NV + 2 dígitos)',
            self::ServiceOrder => 'OS01 (OS + 2 dígitos)',
            self::Quote => 'COT01 (COT + 2 dígitos)',
            self::Factura => 'F001 (F + 3 caracteres, sin FC/FD)',
            self::Boleta => 'B001 (B + 3 caracteres, sin BC/BD)',
            self::CreditNoteFactura => 'FC01 (FC + 2 caracteres)',
            self::CreditNoteBoleta => 'BC01 (BC + 2 caracteres)',
            self::DebitNoteFactura => 'FD01 (FD + 2 caracteres)',
            self::DebitNoteBoleta => 'BD01 (BD + 2 caracteres)',
        };
    }

    public function defaultSeriesForBranchIndex(int $branchNumber): string
    {
        $n = max(1, min(99, $branchNumber));

        return match ($this) {
            self::InternalSaleNote => sprintf('NV%02d', $n),
            self::ServiceOrder => sprintf('OS%02d', $n),
            self::Quote => sprintf('COT%02d', $n),
            self::Factura => sprintf('F%03d', $n),
            self::Boleta => sprintf('B%03d', $n),
            self::CreditNoteFactura => sprintf('FC%02d', $n),
            self::CreditNoteBoleta => sprintf('BC%02d', $n),
            self::DebitNoteFactura => sprintf('FD%02d', $n),
            self::DebitNoteBoleta => sprintf('BD%02d', $n),
        };
    }
}
