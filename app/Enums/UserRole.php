<?php

declare(strict_types=1);

namespace App\Enums;

enum UserRole: string
{
    case GeneralAdmin = 'general_admin';
    case Seller = 'seller';
    case Mechanic = 'mechanic';
    case Cashier = 'cashier';
    case Accountant = 'accountant';
    case BranchManager = 'branch_manager';
    case Operator = 'operator';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $role): string => $role->value,
            self::cases(),
        );
    }

    /**
     * Strict 5 operational roles exposed in /settings/users management.
     *
     * @return list<string>
     */
    public static function assignableByAdmin(): array
    {
        return [
            self::GeneralAdmin->value,
            self::Seller->value,
            self::Mechanic->value,
            self::Cashier->value,
            self::Accountant->value,
        ];
    }

    /**
     * Roles that a branch_manager is permitted to create or assign within their own branch.
     *
     * @return list<string>
     */
    public static function assignableByBranchManager(): array
    {
        return [
            self::Seller->value,
            self::Mechanic->value,
            self::Cashier->value,
            self::Accountant->value,
        ];
    }

    public function requiresBranch(): bool
    {
        return match ($this) {
            self::Seller, self::Mechanic, self::Cashier, self::BranchManager, self::Operator => true,
            self::GeneralAdmin, self::Accountant => false,
        };
    }

    public function forbidsBranch(): bool
    {
        return $this === self::GeneralAdmin;
    }

    /**
     * Maximum allowed discount percentage (4-decimal string for DecimalCalculator).
     */
    public function maxDiscountPercent(): string
    {
        $configured = config('codexal.discount_limits.'.$this->value);

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return match ($this) {
            self::GeneralAdmin => '100.0000',
            self::BranchManager => '15.0000',
            self::Seller, self::Operator => '5.0000',
            self::Mechanic, self::Cashier, self::Accountant => '0.0000',
        };
    }
}
