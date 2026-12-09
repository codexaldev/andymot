<?php

declare(strict_types=1);

namespace App\Enums;

enum BranchContextMode: string
{
    case All = 'all';
    case Branch = 'branch';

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
        return $this === self::All;
    }
}
