<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Board;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Board\BoardNews;
use FreeCountry\Game\Board\BoardRules;
use FreeCountry\Game\Board\Job;
use FreeCountry\Game\Board\JobKind;
use FreeCountry\Game\Board\WindNews;
use FreeCountry\Game\Catalog;
use FreeCountry\Support\SettingsException;
use PHPUnit\Framework\TestCase;

/**
 * The board's numbers from config/balance.php (decisions 52 and 53): each job's count and pay, the
 * board's size, and the second wind's.
 */
final class BoardRulesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    public function testEveryJobInConfigHasItsCountAndPay(): void
    {
        $rules = self::rules();

        self::assertSame(3, $rules->boardSize);
        self::assertCount(12, $rules->jobs());
        foreach (array_keys($rules->jobs()) as $job) {
            self::assertGreaterThanOrEqual(1, $rules->count($job), $job);
            self::assertGreaterThan(0, $rules->pay($job), $job . ' pays supplies.');
        }
        // Decision 60: events, russia-wins and corredor-wins read at a count of 1.
        self::assertSame([1, 1, 1, 3], [$rules->count('events'), $rules->count('russia-wins'), $rules->count('corredor-wins'), $rules->count('wins')]);
    }

    public function testEveryTenthFullBoardGivesASecondWindAtHalfOfFullHealth(): void
    {
        $rules = self::rules();

        // Decision 61: every tenth, not every fifth.
        self::assertSame([10, 2, 50], [$rules->windEvery, $rules->windsHeld, $rules->windHealthPercent]);
        self::assertSame([false, false, false, false, false, true, false, true], array_map($rules->earnsWind(...), [0, 1, 5, 9, 11, 10, 19, 20]));
        self::assertSame([70, 50, 1], [$rules->windHealth(140), $rules->windHealth(101), $rules->windHealth(1)]);
    }

    public function testBadNumbersAreRefusedWithEveryProblem(): void
    {
        $jobs = ['a' => new Job('a', JobKind::Wins), 'b' => new Job('b', JobKind::Events), 'c' => new Job('c', JobKind::Stash)];
        $numbers = ['a' => ['count' => 0, 'pay' => 10], 'b' => ['count' => 1, 'pay' => -1], 'c' => ['count' => 1, 'pay' => 10]];

        try {
            new BoardRules($jobs, $numbers, 2, 0, 0, 0);
            self::fail('Expected the numbers to be refused.');
        } catch (SettingsException $exception) {
            foreach ([
                'bounties.jobs.a.count is 0. It must be 1 to 1000.',
                'bounties.jobs.b.pay is -1. It must be 0 to 100000.',
                'bounties.board_size is 2. It must be 1 to 1.',
                'second_wind.health_percent is 0. It must be 1 to 100.',
                'second_wind.most_held is 0. It must be 1 to 9.',
                'second_wind.full_boards is 0. It must be 1 to 365.',
            ] as $problem) {
                self::assertStringContainsString($problem, $exception->getMessage());
            }
        }

        $this->expectException(SettingsException::class);
        $this->expectExceptionMessage('bounties.jobs must give a count and a pay to each job in config/story.php, in its order: a, b, c.');
        new BoardRules($jobs, ['a' => ['count' => 1, 'pay' => 1], 'c' => ['count' => 1, 'pay' => 1]], 1, 50, 2, 5);
    }

    public function testNewsCarriesToTheNextPageAndBack(): void
    {
        $news = new BoardNews(['riflemen', 'stash'], 20, WindNews::HoldingTwo);
        $back = BoardNews::fromValues($news->toValues());

        self::assertSame(['riflemen', 'stash'], $back->finished);
        self::assertSame(20, $back->pay);
        self::assertSame(WindNews::HoldingTwo, $back->wind);
        self::assertTrue(BoardNews::fromValues(BoardNews::none()->toValues())->isNothing());
        self::assertFalse(BoardNews::fromValues(['pay' => 0, 'wind' => 0])->isNothing(), 'A second wind alone is news.');
        self::assertSame(0, BoardNews::fromValues(['pay' => -5, 'wind' => 9])->pay, 'Never below 0, and no such wind.');
    }

    private static function rules(): BoardRules
    {
        return BoardRules::fromBalance(Balance::load(self::ROOT . '/config/balance.php'), Catalog::load(self::ROOT . '/config')->story());
    }
}
