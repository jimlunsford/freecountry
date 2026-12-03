<?php

declare(strict_types=1);

namespace FreeCountry\View;

/**
 * Small display helpers for the tactical HUD.
 */
final class Hud
{
    /** Segments in a bar. A display choice, not a game number. */
    public const SEGMENTS = 10;

    /**
     * How many segments of a bar to light for $value out of $max.
     *
     * A bar is only full at the maximum, and any value above zero lights at least
     * one segment, so "almost dead" never looks like "dead".
     */
    public static function litSegments(int $value, int $max, int $segments = self::SEGMENTS): int
    {
        if ($max <= 0 || $value <= 0 || $segments <= 0) {
            return 0;
        }

        if ($value >= $max) {
            return $segments;
        }

        $lit = intdiv($value * $segments, $max);

        return max(1, min($segments - 1, $lit));
    }

    /**
     * A number padded with zeros for a fixed-width readout, like 7 to "007".
     */
    public static function pad(int $value, int $width = 3): string
    {
        $sign = $value < 0 ? '-' : '';

        return $sign . str_pad((string) abs($value), $width, '0', STR_PAD_LEFT);
    }
}
