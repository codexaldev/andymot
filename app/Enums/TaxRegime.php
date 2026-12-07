<?php

declare(strict_types=1);

namespace App\Enums;

enum TaxRegime: string
{
    case Nrus = 'NRUS';
    case Rer = 'RER';
    case Rmt = 'RMT';
    case General = 'GENERAL';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $regime): string => $regime->value,
            self::cases(),
        );
    }

    public function allowsFacturas(): bool
    {
        return $this !== self::Nrus;
    }

    public function discriminatesIgv(): bool
    {
        return $this !== self::Nrus;
    }
}
