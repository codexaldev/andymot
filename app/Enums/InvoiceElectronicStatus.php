<?php

declare(strict_types=1);

namespace App\Enums;

enum InvoiceElectronicStatus: string
{
    case NotApplicable = 'not_applicable';
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Voided = 'voided';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $status): string => $status->value,
            self::cases(),
        );
    }
}
