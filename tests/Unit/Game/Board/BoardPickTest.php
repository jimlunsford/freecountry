<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Board;

use FreeCountry\Balance\Balance;
use FreeCountry\Clock\GameClock;
use FreeCountry\Game\Board\BoardPick;
use FreeCountry\Game\Board\BoardRules;
use FreeCountry\Game\Catalog;
use PHPUnit\Framework\TestCase;

/**
 * The board for a game day (decision 52): three different jobs from the twelve in config/story.php,
 * the same for everyone, from the game day alone, new at 0400.
 */
final class BoardPickTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    public function testTheBoardIsTheSameForEveryoneOnAGameDayThreeDifferentJobs(): void
    {
        $rules = self::rules();
        $jobs = array_keys($rules->jobs());

        for ($day = 0; $day < 60; $day++) {
            $gameDay = GameClock::addDays('2026-12-01', $day);
            $board = $rules->board($gameDay);
            self::assertCount(3, $board, $gameDay);
            self::assertSame($board, array_values(array_unique($board)), $gameDay . ': no job twice.');
            self::assertSame([], array_diff($board, $jobs), $gameDay . ': only jobs from config/story.php.');
            self::assertSame($board, $rules->board($gameDay), $gameDay . ': nothing stored, nothing random.');
        }
    }

    public function testTheBoardsDoNotChangeBetweenReleases(): void
    {
        // A change to the pick would change everyone's board in the middle of a game day.
        $rules = self::rules();

        self::assertSame(['no-bandage', 'wins', 'riflemen'], $rules->board('2026-12-02'));
        self::assertSame(['other-wins', 'stash', 'no-fall-back'], $rules->board('2026-12-03'));
        self::assertSame(['no-bandage', 'stash', 'wins'], $rules->board('2026-12-05'));
    }

    public function testANewBoardGoesUpAt0400Eastern(): void
    {
        $rules = self::rules();
        $clock = GameClock::fromBalance(Balance::load(self::ROOT . '/config/balance.php'));
        $before = $clock->day(new \DateTimeImmutable('2026-12-04 03:59:59', new \DateTimeZone('America/New_York')));
        $after = $clock->day(new \DateTimeImmutable('2026-12-04 04:00:00', new \DateTimeZone('America/New_York')));

        self::assertSame(['2026-12-03', '2026-12-04'], [$before, $after]);
        self::assertSame([], array_intersect($rules->board($before), $rules->board($after)), 'No job is up two days running.');
    }

    public function testEachRunOfFourDaysPutsUpEveryJobOnceAndNoJobTwoDaysRunning(): void
    {
        $rules = self::rules();
        $jobs = array_keys($rules->jobs());
        self::assertSame(4, BoardPick::days(count($jobs), 3));

        $first = GameClock::dayNumber('2026-12-01');
        $start = GameClock::addDays('2026-12-01', 4 - $first % 4);
        $before = [];
        for ($run = 0; $run < 100; $run++) {
            $seen = [];
            for ($day = 0; $day < 4; $day++) {
                $board = $rules->board(GameClock::addDays($start, 4 * $run + $day));
                self::assertSame([], array_intersect($board, $before), 'No job two days running.');
                $seen = [...$seen, ...$board];
                $before = $board;
            }
            sort($seen);
            $sorted = $jobs;
            sort($sorted);
            self::assertSame($sorted, $seen, 'Run ' . $run);
        }
    }

    public function testABoardNeedsThreeBoardsOfJobs(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        BoardPick::jobs(['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'], 3, '2026-12-03');
    }

    private static function rules(): BoardRules
    {
        return BoardRules::fromBalance(Balance::load(self::ROOT . '/config/balance.php'), Catalog::load(self::ROOT . '/config')->story());
    }
}
