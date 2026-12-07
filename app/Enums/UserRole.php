<?php

declare(strict_types=1);

namespace App\Enums;

enum UserRole: string
{
    case GeneralAdmin = 'general_admin';
    case BranchManager = 'branch_manager';
    case Operator = 'operator';
    case Accountant = 'accountant';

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
     * Roles that a branch_manager is permitted to create or assign within their own branch (R-RBAC-01).
     *
     * @return list<string>
     */
    public static function assignableByBranchManager(): array
    {
        return [
            self::Operator->value,
            self::Accountant->value,
        ];
    }

    public function requiresBranch(): bool
    {
        return match ($this) {
            self::BranchManager, self::Operator => true,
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
            self::Operator => '5.0000',
            self::Accountant => '0.0000',
        };
    }
}
