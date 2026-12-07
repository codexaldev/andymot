<?php

declare(strict_types=1);

namespace App\Enums;

enum BranchContextMode: string
{
    case Branch = 'branch';
    case GlobalOperational = 'global_operational';
    case GlobalFiscal = 'global_fiscal';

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

    public function isGlobal(): bool
    {
        return $this !== self::Branch;
    }
}
