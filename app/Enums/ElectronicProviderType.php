<?php

declare(strict_types=1);

namespace App\Enums;

enum ElectronicProviderType: string
{
    case Fake = 'fake';
    case PseHttp = 'pse_http';
    case Greenter = 'greenter';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
