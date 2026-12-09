<?php

declare(strict_types=1);

namespace App\Enums;

enum AlertCategory: string
{
    case LowStock = 'low_stock';
    case ElectronicIssue = 'electronic_issue';
    case OverdueCredit = 'overdue_credit';
    case StaleStockOrder = 'stale_stock_order';
    case OverdueReminder = 'overdue_reminder';
    case CashDiscrepancy = 'cash_discrepancy';
    case CertificateExpiry = 'certificate_expiry';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $category): string => $category->value,
            self::cases(),
        );
    }
}
