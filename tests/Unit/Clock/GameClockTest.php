<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Clock;

use FreeCountry\Balance\Balance;
use FreeCountry\Clock\GameClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GameClockTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function moments(): iterable
    {
        yield 'winter morning' => ['2026-01-15 09:05:00', '0405', 'EST'];
        yield 'summer morning' => ['2026-07-01 08:00:00', '0400', 'EDT'];
        yield 'midnight is 0000' => ['2026-01-15 05:00:00', '0000', 'EST'];
        yield 'late evening' => ['2026-01-16 04:59:00', '2359', 'EST'];
        yield 'just before spring forward' => ['2026-03-08 06:59:00', '0159', 'EST'];
        yield 'just after spring forward' => ['2026-03-08 07:00:00', '0300', 'EDT'];
    }

    #[DataProvider('moments')]
    public function testShowsGameTimeOnA24HourClock(string $utc, string $time, string $zone): void
    {
        $moment = self::utc($utc);

        self::assertSame($time, self::clock()->time($moment));
        self::assertSame($zone, self::clock()->zoneLabel($moment));
    }

    public function testWhenShowsTheTimeTodayAndTheDateOnOtherDaysInGameTime(): void
    {
        $now = self::utc('2026-12-04 15:00:00');
        $clock = self::clock();

        self::assertSame('0001', $clock->when(self::utc('2026-12-04 05:01:00'), $now), 'Today, by the calendar in game time.');
        self::assertSame('Dec 3, 2359', $clock->when(self::utc('2026-12-04 04:59:00'), $now), 'Yesterday in game time, though today in UTC.');
        self::assertSame('Jan 2, 0930', $clock->when(self::utc('2026-01-02 14:30:00'), $now), 'Earlier this year.');
        self::assertSame('Dec 31, 2025, 1900', $clock->when(self::utc('2026-01-01 00:00:00'), $now), 'Another year.');
    }

    public function testNowComesFromTheInjectedClockInGameTime(): void
    {
        $clock = new GameClock(
            'America/New_York',
            '0400',
            static fn (): \DateTimeImmutable => self::utc('2026-12-03 09:00:00'),
        );

        $now = $clock->now();

        self::assertSame('2026-12-03 04:00', $now->format('Y-m-d H:i'));
        self::assertSame('America/New_York', $now->getTimezone()->getName());
    }

    public function testTheZoneAndTheResetComeFromTheBalanceFile(): void
    {
        $clock = GameClock::fromBalance(new Balance(['clock' => ['timezone' => 'America/New_York', 'daily_reset' => '0400']]));

        self::assertSame('America/New_York', $clock->zone()->getName());
        self::assertSame('0400', $clock->dailyReset());
    }

    public function testAnUnknownZoneIsAnError(): void
    {
        $this->expectException(\Exception::class);

        new GameClock('Mars/Olympus_Mons', '0400');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badResetTimes(): iterable
    {
        yield 'words' => ['4 a.m.'];
        yield 'a colon' => ['04:00'];
        yield 'hour 24' => ['2400'];
        yield 'minute 60' => ['0460'];
        yield 'three digits' => ['400'];
    }

    #[DataProvider('badResetTimes')]
    public function testTheResetMustBeA24HourTime(string $reset): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new GameClock('America/New_York', $reset);
    }

    /**
     * Game days start at 0400 Eastern, whatever the season.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function days(): iterable
    {
        yield 'one second before the reset' => ['2026-12-03 08:59:59', '2026-12-02'];
        yield 'the reset' => ['2026-12-03 09:00:00', '2026-12-03'];
        yield 'midnight belongs to the day before' => ['2026-12-04 05:00:00', '2026-12-03'];
        yield 'last second of the day' => ['2026-12-04 08:59:59', '2026-12-03'];
        yield 'summer, one second before' => ['2026-07-01 07:59:59', '2026-06-30'];
        yield 'summer, the reset' => ['2026-07-01 08:00:00', '2026-07-01'];
        yield 'new year' => ['2027-01-01 09:00:00', '2027-01-01'];
        yield 'new year, before the reset' => ['2027-01-01 08:00:00', '2026-12-31'];
        yield 'spring forward, 0159 EST' => ['2026-03-08 06:59:00', '2026-03-07'];
        yield 'spring forward, 0359 EDT' => ['2026-03-08 07:59:59', '2026-03-07'];
        yield 'spring forward, 0400 EDT' => ['2026-03-08 08:00:00', '2026-03-08'];
        yield 'fall back, 0159 EDT' => ['2026-11-01 05:59:00', '2026-10-31'];
        yield 'fall back, the second 0100' => ['2026-11-01 06:00:00', '2026-10-31'];
        yield 'fall back, 0300 EST is still the day before' => ['2026-11-01 08:00:00', '2026-10-31'];
        yield 'fall back, 0400 EST' => ['2026-11-01 09:00:00', '2026-11-01'];
    }

    #[DataProvider('days')]
    public function testEachMomentBelongsToAGameDay(string $utc, string $day): void
    {
        self::assertSame($day, self::clock()->day(self::utc($utc)));
    }

    public function testAGameDayStartsAt0400GameTime(): void
    {
        $clock = self::clock();

        self::assertSame('2026-12-03 09:00:00', $clock->dayStarts('2026-12-03')->format('Y-m-d H:i:s'));
        self::assertSame('UTC', $clock->dayStarts('2026-12-03')->getTimezone()->getName());
        self::assertSame('2026-07-01 08:00:00', $clock->dayStarts('2026-07-01')->format('Y-m-d H:i:s'));
        self::assertSame('0400', $clock->time($clock->dayStarts('2026-03-08')));
        self::assertSame('0400', $clock->time($clock->dayStarts('2026-11-01')));
    }

    public function testMostGameDaysLast24Hours(): void
    {
        self::assertSame(24 * 3600, self::length('2026-12-03'));
        self::assertSame(24 * 3600, self::length('2026-07-01'));
    }

    public function testTheGameDayTheClocksSpringForwardLasts23Hours(): void
    {
        self::assertSame(23 * 3600, self::length('2026-03-07'));
        self::assertSame(24 * 3600, self::length('2026-03-08'));
    }

    public function testTheGameDayTheClocksFallBackLasts25Hours(): void
    {
        self::assertSame(25 * 3600, self::length('2026-10-31'));
        self::assertSame(24 * 3600, self::length('2026-11-01'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function nextResets(): iterable
    {
        yield 'afternoon' => ['2026-12-03 20:00:00', '2026-12-04 09:00:00'];
        yield 'at the reset, the next one is a day away' => ['2026-12-03 09:00:00', '2026-12-04 09:00:00'];
        yield 'just before the reset' => ['2026-12-04 08:59:59', '2026-12-04 09:00:00'];
        yield 'spring forward night: two hours left at 0100 EST' => ['2026-03-08 06:00:00', '2026-03-08 08:00:00'];
        yield 'fall back night: four hours left at 0100 EDT' => ['2026-11-01 05:00:00', '2026-11-01 09:00:00'];
    }

    #[DataProvider('nextResets')]
    public function testFindsTheNextReset(string $utc, string $next): void
    {
        self::assertSame($next, self::clock()->nextReset(self::utc($utc))->format('Y-m-d H:i:s'));
    }

    public function testCountsDaysWithoutCaringAboutTheClock(): void
    {
        self::assertSame('2027-01-01', GameClock::addDays('2026-12-31', 1));
        self::assertSame('2028-02-29', GameClock::addDays('2028-02-28', 1));
        self::assertSame('2026-03-01', GameClock::addDays('2026-02-28', 1));
        self::assertSame('2026-12-01', GameClock::addDays('2026-12-03', -2));
        self::assertSame('2026-11-01', GameClock::addDays('2026-10-31', 1));
        self::assertSame(0, GameClock::dayNumber('1970-01-01'));
        self::assertSame(1, GameClock::dayNumber('1970-01-02'));
        self::assertSame(GameClock::dayNumber('2026-03-07') + 1, GameClock::dayNumber('2026-03-08'));
        self::assertSame(GameClock::dayNumber('2026-10-31') + 1, GameClock::dayNumber('2026-11-01'));
        self::assertSame(3, GameClock::daysBetween('2026-12-03', '2026-12-06'));
        self::assertSame(-1, GameClock::daysBetween('2026-12-03', '2026-12-02'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badDays(): iterable
    {
        yield 'no such date' => ['2026-02-30'];
        yield 'short month' => ['2026-12-3'];
        yield 'a word' => ['tomorrow'];
        yield 'a time too' => ['2026-12-03 04:00'];
    }

    #[DataProvider('badDays')]
    public function testRefusesSomethingThatIsNotADay(string $day): void
    {
        $this->expectException(\InvalidArgumentException::class);

        GameClock::addDays($day, 1);
    }

    private static function clock(): GameClock
    {
        return new GameClock('America/New_York', '0400');
    }

    private static function utc(string $moment): \DateTimeImmutable
    {
        return new \DateTimeImmutable($moment, new \DateTimeZone('UTC'));
    }

    /**
     * How long a game day lasts, in seconds.
     */
    private static function length(string $day): int
    {
        $clock = self::clock();

        return $clock->dayStarts(GameClock::addDays($day, 1))->getTimestamp() - $clock->dayStarts($day)->getTimestamp();
    }
}
