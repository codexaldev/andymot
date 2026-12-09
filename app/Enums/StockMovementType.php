<?php

declare(strict_types=1);

namespace App\Enums;

enum StockMovementType: string
{
    case OpeningBalance = 'opening_balance';
    case PurchaseIn = 'purchase_in';
    case DirectIn = 'direct_in';
    case DirectOut = 'direct_out';
    case ReservationCommitOut = 'reservation_commit_out';
    case WarrantyOut = 'warranty_out';
    case CustomerReturnIn = 'customer_return_in';
    case SupplierReturnOut = 'supplier_return_out';
    case AdjustmentIn = 'adjustment_in';
    case AdjustmentOut = 'adjustment_out';
    case TransferIn = 'transfer_in';
    case TransferOut = 'transfer_out';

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

    public function isInbound(): bool
    {
        return match ($this) {
            self::OpeningBalance, self::PurchaseIn, self::DirectIn, self::CustomerReturnIn, self::AdjustmentIn, self::TransferIn => true,
            default => false,
        };
    }

    public function isOutbound(): bool
    {
        return ! $this->isInbound();
    }

    public function direction(): string
    {
        return $this->isInbound() ? 'in' : 'out';
    }
}
