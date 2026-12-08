<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Yape = 'yape';
    case Plin = 'plin';
    case BankTransfer = 'bank_transfer';
    case Card = 'card';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $method): string => $method->value,
            self::cases(),
        );
    }

    public function requiresBank(): bool
    {
        return $this === self::BankTransfer;
    }

    public function requiresWalletAccount(): bool
    {
        return $this === self::Yape || $this === self::Plin;
    }
}
