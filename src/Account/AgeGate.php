<?php

declare(strict_types=1);

namespace FreeCountry\Account;

/**
 * The age check at sign-up. Players must be 13 or older.
 *
 * Only the birth month and year are asked for, so the birthday itself is unknown. During the
 * birth month of the 13th year a player may or may not be 13 yet, so they count as 12 until
 * that month ends. That errs toward keeping a 12-year-old out.
 */
final class AgeGate
{
    /**
     * True when someone born in that month and year is surely 13 or older on $today.
     * $today is a date in the game's time zone.
     */
    public static function oldEnough(int $month, int $year, \DateTimeInterface $today): bool
    {
        $thisMonth = (int) $today->format('Y') * 12 + (int) $today->format('n');
        $thirteenthBirthdayMonth = ($year + Rules::MIN_AGE) * 12 + $month;

        return $thisMonth > $thirteenthBirthdayMonth;
    }

    /**
     * The birth years the form offers, newest first: this year back to OLDEST_AGE years ago.
     *
     * @return list<int>
     */
    public static function years(\DateTimeInterface $today): array
    {
        $now = (int) $today->format('Y');

        return range($now, $now - Rules::OLDEST_AGE);
    }

    /**
     * Why a month and year won't do, or null if they are a real month in the offered range.
     */
    public static function problem(?int $month, ?int $year, \DateTimeInterface $today): ?string
    {
        if ($month === null || $month < 1 || $month > 12) {
            return 'Pick the month you were born.';
        }

        if ($year === null || !in_array($year, self::years($today), true)) {
            return 'Pick the year you were born.';
        }

        $born = $year * 12 + $month;
        $now = (int) $today->format('Y') * 12 + (int) $today->format('n');
        if ($born > $now) {
            return 'That month hasn\'t happened yet. Pick the month you were born.';
        }

        return null;
    }
}
