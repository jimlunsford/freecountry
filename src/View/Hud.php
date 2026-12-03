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
     * Time left as a timer, like "17:59:12". Never below "00:00:00". On the day the clocks fall
     * back, a game day lasts 25 hours, so the hours can reach 24.
     */
    public static function countdown(int $seconds): string
    {
        $seconds = max(0, $seconds);

        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    /**
     * Time left in words, for screen readers: "17 hours 59 minutes", "1 hour", "less than a
     * minute".
     */
    public static function duration(int $seconds): string
    {
        $minutes = intdiv(max(0, $seconds), 60);
        if ($minutes === 0) {
            return 'less than a minute';
        }

        $hours = intdiv($minutes, 60);
        $minutes %= 60;
        $parts = [];
        if ($hours > 0) {
            $parts[] = $hours . ($hours === 1 ? ' hour' : ' hours');
        }
        if ($minutes > 0) {
            $parts[] = $minutes . ($minutes === 1 ? ' minute' : ' minutes');
        }

        return implode(' ', $parts);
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
