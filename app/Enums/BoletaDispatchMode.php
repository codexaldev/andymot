<?php

declare(strict_types=1);

namespace App\Enums;

enum BoletaDispatchMode: string
{
    case Individual = 'individual';
    case DailySummary = 'daily_summary';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
