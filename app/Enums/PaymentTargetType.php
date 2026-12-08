<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentTargetType: string
{
    case CustomerReceipt = 'customer_receipt';
    case SupplierPayment = 'supplier_payment';
    case CustomerRefund = 'customer_refund';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $target): string => $target->value,
            self::cases(),
        );
    }
}
