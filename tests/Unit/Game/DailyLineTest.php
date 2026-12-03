<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game;

use FreeCountry\Clock\GameClock;
use FreeCountry\Game\DailyLine;
use PHPUnit\Framework\TestCase;

final class DailyLineTest extends TestCase
{
    public function testEveryoneGetsTheSameLineOnTheSameDay(): void
    {
        $lines = self::lines(30);

        self::assertSame(
            DailyLine::pick($lines, '2026-12-03', 'starikov'),
            DailyLine::pick($lines, '2026-12-03', 'starikov'),
        );
    }

    public function testNoLineRepeatsUntilAllHavePlayed(): void
    {
        $lines = self::lines(30);
        $first = self::firstDayOfARun(30);

        for ($run = 0; $run < 12; $run++) {
            $played = [];
            for ($day = 0; $day < 30; $day++) {
                $played[] = DailyLine::pick($lines, GameClock::addDays($first, $run * 30 + $day), 'starikov');
            }
            self::assertEqualsCanonicalizing($lines, $played, 'Run ' . $run . ' plays each line once.');
        }
    }

    public function testTheOrderIsShuffledAndChangesFromRunToRun(): void
    {
        $lines = self::lines(30);
        $first = self::firstDayOfARun(30);

        $runs = [];
        for ($run = 0; $run < 3; $run++) {
            $order = [];
            for ($day = 0; $day < 30; $day++) {
                $order[] = DailyLine::pick($lines, GameClock::addDays($first, $run * 30 + $day), 'starikov');
            }
            self::assertNotSame($lines, $order, 'Not the written order.');
            $runs[] = $order;
        }

        self::assertNotSame($runs[0], $runs[1]);
        self::assertNotSame($runs[1], $runs[2]);
    }

    public function testTheLineChangesEveryDay(): void
    {
        foreach ([2, 3, 10, 30] as $count) {
            $lines = self::lines($count);
            $previous = null;
            for ($day = 0; $day < 1000; $day++) {
                $line = DailyLine::pick($lines, GameClock::addDays('2026-01-01', $day), 'harlan');
                self::assertNotSame($previous, $line, sprintf('%d lines, day %d.', $count, $day));
                $previous = $line;
            }
        }
    }

    public function testEachSeedHasItsOwnOrder(): void
    {
        $lines = self::lines(30);
        $first = self::firstDayOfARun(30);

        $starikov = [];
        $harlan = [];
        for ($day = 0; $day < 30; $day++) {
            $starikov[] = DailyLine::pick($lines, GameClock::addDays($first, $day), 'starikov');
            $harlan[] = DailyLine::pick($lines, GameClock::addDays($first, $day), 'harlan');
        }

        self::assertNotSame($starikov, $harlan);
    }

    public function testOneLineAlwaysPlays(): void
    {
        self::assertSame('Only line', DailyLine::pick(['Only line'], '2026-12-03', 'starikov'));
        self::assertSame('Only line', DailyLine::pick(['Only line'], '2026-12-04', 'starikov'));
    }

    /**
     * The order is fixed by the seed, so a change to the picker shows up here before players
     * see a different line than the day before.
     */
    public function testTheOrderIsStable(): void
    {
        self::assertSame([0, 3, 1, 4, 2], DailyLine::order(5, 4158, 'starikov'));
    }

    /**
     * @return non-empty-list<string>
     */
    private static function lines(int $count): array
    {
        return array_map(static fn (int $n): string => 'Line ' . $n, range(1, max(1, $count)));
    }

    /**
     * The first game day of a run on or after Dec 3, 2026.
     */
    private static function firstDayOfARun(int $count): string
    {
        $day = '2026-12-03';
        while (GameClock::dayNumber($day) % $count !== 0) {
            $day = GameClock::addDays($day, 1);
        }

        return $day;
    }
}
