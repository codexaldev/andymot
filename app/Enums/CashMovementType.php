<?php

declare(strict_types=1);

namespace App\Enums;

enum CashMovementType: string
{
    case CustomerCashIn = 'customer_cash_in';
    case SupplierCashOut = 'supplier_cash_out';
    case CustomerRefundOut = 'customer_refund_out';
    case PaymentVoidReversal = 'payment_void_reversal';
    case ManualIn = 'manual_in';
    case ManualOut = 'manual_out';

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

    public function isManual(): bool
    {
        return $this === self::ManualIn || $this === self::ManualOut;
    }
}
