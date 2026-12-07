<?php

declare(strict_types=1);

namespace FreeCountry\Clock;

use FreeCountry\Balance\Balance;

/**
 * Game time. The game runs on Eastern time and the 24-hour clock everywhere.
 *
 * The time zone and the daily reset come from the balance file (clock.timezone and
 * clock.daily_reset). Stored times are UTC; this class converts them for display, as in
 * "0400 EST".
 *
 * A game day runs from one daily reset to the next. It is named by the date, in game time, on
 * which it starts: game day "2026-12-03" runs from 0400 on Dec 3 to 0400 on Dec 4, Eastern.
 * Because of daylight saving time, the game day the clocks spring forward lasts 23 hours and
 * the one they fall back lasts 25.
 */
final class GameClock
{
    /** A game day's name, like "2026-12-03". */
    private const DAY = '/\A\d{4}-\d{2}-\d{2}\z/';

    private readonly \DateTimeZone $zone;

    private readonly int $resetHour;

    private readonly int $resetMinute;

    /**
     * @param string $dailyReset When a new game day starts, in game time, like "0400".
     * @param (\Closure(): \DateTimeImmutable)|null $now Tests pass a fixed moment here.
     */
    public function __construct(
        string $timezone,
        private readonly string $dailyReset,
        private readonly ?\Closure $now = null,
    ) {
        $this->zone = new \DateTimeZone($timezone);

        if (preg_match('/\A([01]\d|2[0-3])([0-5]\d)\z/', $dailyReset, $match) !== 1) {
            throw new \InvalidArgumentException(sprintf(
                'The daily reset must be a 24-hour time like "0400", got "%s".',
                $dailyReset,
            ));
        }
        $this->resetHour = (int) $match[1];
        $this->resetMinute = (int) $match[2];
    }

    /**
     * @param (\Closure(): \DateTimeImmutable)|null $now Tests pass a fixed moment here.
     */
    public static function fromBalance(Balance $balance, ?\Closure $now = null): self
    {
        return new self($balance->string('clock.timezone'), $balance->string('clock.daily_reset'), $now);
    }

    public function zone(): \DateTimeZone
    {
        return $this->zone;
    }

    /**
     * When a new game day starts, in game time, like "0400".
     */
    public function dailyReset(): string
    {
        return $this->dailyReset;
    }

    public function now(): \DateTimeImmutable
    {
        $now = $this->now !== null ? ($this->now)() : new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return $now->setTimezone($this->zone);
    }

    /**
     * 24-hour game time with no colon, like "0400" or "2215".
     */
    public function time(\DateTimeInterface $moment): string
    {
        return $this->inZone($moment)->format('Hi');
    }

    /**
     * When something happened, as the radio net shows it: "1432" on today's date, "Dec 5, 1432" on
     * another date this year and "Dec 5, 2025, 1432" in another year. Dates are by the calendar in
     * game time, not by the game day, so a post at 0200 shows as today's.
     */
    public function when(\DateTimeInterface $moment, \DateTimeInterface $now): string
    {
        $local = $this->inZone($moment);
        $today = $this->inZone($now);

        return match (true) {
            $local->format('Y-m-d') === $today->format('Y-m-d') => $local->format('Hi'),
            $local->format('Y') === $today->format('Y') => $local->format('M j, Hi'),
            default => $local->format('M j, Y, Hi'),
        };
    }

    /**
     * The zone's short name at that moment: "EST" in winter, "EDT" in summer.
     */
    public function zoneLabel(\DateTimeInterface $moment): string
    {
        return $this->inZone($moment)->format('T');
    }

    /**
     * The game day a moment belongs to, like "2026-12-03". Until the daily reset, a moment
     * still belongs to the game day before: 0359 on Dec 4 is in game day "2026-12-03".
     */
    public function day(\DateTimeInterface $moment): string
    {
        $local = $this->inZone($moment);
        $date = $local->format('Y-m-d');

        return $moment < $this->dayStarts($date) ? self::addDays($date, -1) : $date;
    }

    /**
     * The moment a game day starts: the daily reset on its date, in game time. Returned in UTC.
     */
    public function dayStarts(string $day): \DateTimeImmutable
    {
        $start = new \DateTimeImmutable(
            sprintf('%s %02d:%02d:00', self::date($day)->format('Y-m-d'), $this->resetHour, $this->resetMinute),
            $this->zone,
        );

        return $start->setTimezone(new \DateTimeZone('UTC'));
    }

    /**
     * The next daily reset after a moment: when the moment's game day ends. Returned in UTC.
     */
    public function nextReset(\DateTimeInterface $moment): \DateTimeImmutable
    {
        return $this->dayStarts(self::addDays($this->day($moment), 1));
    }

    /**
     * A game day moved by a number of days: addDays("2026-12-31", 1) is "2027-01-01".
     */
    public static function addDays(string $day, int $days): string
    {
        return self::date($day)->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    /**
     * How many days a game day comes after 1970-01-01. Code that walks through days, such as
     * picking the day's line, counts with this instead of keeping state.
     */
    public static function dayNumber(string $day): int
    {
        return intdiv(self::date($day)->getTimestamp(), 86400);
    }

    /**
     * Days from one game day to another: daysBetween("2026-12-03", "2026-12-05") is 2.
     */
    public static function daysBetween(string $from, string $to): int
    {
        return self::dayNumber($to) - self::dayNumber($from);
    }

    /**
     * A game day's date, at midnight UTC. Counting days in UTC keeps every day 24 hours long.
     */
    private static function date(string $day): \DateTimeImmutable
    {
        $date = preg_match(self::DAY, $day) === 1
            ? \DateTimeImmutable::createFromFormat('!Y-m-d', $day, new \DateTimeZone('UTC'))
            : false;
        if ($date === false || $date->format('Y-m-d') !== $day) {
            throw new \InvalidArgumentException(sprintf('Not a game day: "%s". Write it as YYYY-MM-DD.', $day));
        }

        return $date;
    }

    private function inZone(\DateTimeInterface $moment): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($moment)->setTimezone($this->zone);
    }
}
