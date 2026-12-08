<?php

declare(strict_types=1);

namespace App\Enums;

enum ExteriorConditionTag: string
{
    case GoodCondition = 'good_condition';
    case Scratches = 'scratches';
    case Dents = 'dents';
    case BrokenGlass = 'broken_glass';
    case TornCanopy = 'torn_canopy';
    case DamagedLights = 'damaged_lights';
    case MissingTrim = 'missing_trim';
    case RustCorrosion = 'rust_corrosion';
    case OilLeak = 'oil_leak';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $tag): string => $tag->value,
            self::cases(),
        );
    }
}
