<?php

declare(strict_types=1);

namespace App\Enums;

enum CommissionAccrualMode: string
{
    case OnFullPayment = 'on_full_payment';
    case Proportional = 'proportional';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $mode): string => $mode->value,
            self::cases(),
        );
    }
}
