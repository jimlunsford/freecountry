<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Game;

use FreeCountry\Balance\Balance;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Game\Board\Boards;
use FreeCountry\Game\Board\PlayerBoard;
use FreeCountry\Game\Board\SecondWindRefusal;
use FreeCountry\Game\Board\SecondWindRefused;
use FreeCountry\Game\Board\SecondWinds;
use FreeCountry\Game\Board\WindNews;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Patrol\Patrol;
use FreeCountry\Game\Patrol\PatrolRefused;
use FreeCountry\Game\Patrol\PatrolRules;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\Patrol\PatrolStatus;
use FreeCountry\Game\Patrol\Refusal;
use FreeCountry\Game\Patrol\Risk;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Game\Story\GuidedFight;
use FreeCountry\Game\Story\InvasionNight;
use FreeCountry\Game\Town\Stash;
use FreeCountry\Game\Town\TownRefused;
use FreeCountry\Tests\Support\AccountTestCase;
use FreeCountry\Tests\Support\ScriptedDice;
use FreeCountry\Tests\Support\StoryStart;

/**
 * The safehouse board and the second wind on the server (decisions 52 and 53): what each action
 * counts, a job that pays once, the full-board days and the second winds they give, and using one.
 * The dice are scripted, with the numbers in config/balance.php. The test clock starts at 1000 EST
 * on Dec 3, 2026, whose board is other-wins, stash and no-fall-back. Most tests set their own.
 *
 * The fights used here:
 *   The motor rifleman, a Russian rifleman: health 30. The player hits 93 percent of the time, for
 *   13 at a swing of 125. It hits back 89 percent of the time, for 10 at a swing of 100.
 *   The halcón, El Corredor's scout: health 24. The player hits for 14 at a swing of 125.
 */
final class BoardsTest extends AccountTestCase
{
    private const SEED = 4242;

    /** A win's last roll is for a drop: one in gear.drop_one_in drops. Anything but 1 drops nothing. */
    private const NO_DROP = 2;

    /** The rifleman's place in the Patrol role weights: after 22 for scouts. */
    private const RIFLEMAN_ON_PATROL = 23;

    private ScriptedDice $dice;

    private int $playerId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dice = new ScriptedDice();
        $this->playerId = $this->makePlayer()->id;
    }

    // The board ------------------------------------------------------------------------------------

    public function testEveryoneHasTheDaysBoardAndANewOneComesAt0400(): void
    {
        $other = $this->makePlayer('bo@example.com', name: 'Bo')->id;
        $boards = $this->store();

        self::assertSame(['other-wins', 'stash', 'no-fall-back'], $this->board()->jobs);
        self::assertSame($this->board()->jobs, $boards->current($other, '2026-12-03')->jobs);

        $this->stash()->stash($this->playerId, 50, 0, 30, $this->now);
        self::assertSame(['stash' => 30], $this->progress());

        $this->now = new \DateTimeImmutable('2026-12-04 09:00:00', new \DateTimeZone('UTC')); // 0400 EST
        $tomorrow = $this->board();
        self::assertSame('2026-12-04', $tomorrow->gameDay);
        self::assertSame([], array_intersect(['other-wins', 'stash', 'no-fall-back'], $tomorrow->jobs), 'A new board.');
        self::assertSame([], $tomorrow->progress, 'Unfinished jobs go away.');

        // The new day's first count clears the days before.
        $this->store()->setBoard($this->playerId, ['stash', 'riflemen', 'scouts'], $this->now);
        $this->stash()->stash($this->playerId, 20, 30, 5, $this->now);
        self::assertSame(1, $this->rows('player_bounties'));
    }

    public function testAWinCountsTowardItsJobsAndAFinishedJobPaysOnceIntoCarriedSupplies(): void
    {
        $this->store()->setBoard($this->playerId, ['riflemen', 'wins', 'russia-wins'], $this->now);

        // A win over a Russian rifleman finishes two jobs that ask for 1, and each pays.
        $won = $this->winRifleman();
        self::assertSame(['riflemen', 'russia-wins'], $won->board->finished);
        self::assertSame(20, $won->board->pay);
        self::assertNull($won->board->wind);
        self::assertSame(['riflemen' => 1, 'russia-wins' => 1, 'wins' => 1], $this->progress());
        self::assertEqualsCanonicalizing(['riflemen', 'russia-wins'], $this->board()->done);
        self::assertSame(50 + $won->changes->supplies + 20, $this->state()->supplies, 'The pay lands in carried supplies.');
        self::assertSame(15, $won->changes->xp, 'No XP from the board: the win\'s alone.');
        self::assertStringContainsString('"job":"riflemen","pay":10', $this->log());
        self::assertStringContainsString('"job":"russia-wins","pay":10', $this->log());

        // A double tap: the same move again changes nothing.
        $supplies = $this->state()->supplies;
        $this->assertPatrolRefused(Refusal::MoveStale, fn () => $this->patrols()->move($this->playerId, 1, 0, Move::FightItOut, $this->now));
        self::assertSame(['riflemen' => 1, 'russia-wins' => 1, 'wins' => 1], $this->progress());
        self::assertSame($supplies, $this->state()->supplies);

        // The second win counts toward wins alone. The jobs that are done pay no more.
        $second = $this->winRifleman(1);
        self::assertSame([], $second->board->finished);
        self::assertSame(0, $second->board->pay);
        self::assertSame(['riflemen' => 1, 'russia-wins' => 1, 'wins' => 2], $this->progress());
        self::assertSame($supplies + $second->changes->supplies, $this->state()->supplies);

        // The third finishes wins.
        $supplies = $this->state()->supplies;
        $third = $this->winRifleman(2);
        self::assertSame(['wins'], $third->board->finished);
        self::assertSame(['riflemen' => 1, 'russia-wins' => 1, 'wins' => 3], $this->progress());
        self::assertSame($supplies + $third->changes->supplies + 10, $this->state()->supplies);
        $stored = $this->patrols()->latest($this->playerId);
        self::assertNotNull($stored);
        self::assertSame(['wins'], $stored->board->finished, 'The result keeps what the patrol did on the board.');
    }

    public function testALossCountsItsHitsButNoWinAndTheJobsPayAfterItTakesCarriedSupplies(): void
    {
        $this->store()->setBoard($this->playerId, ['steady-shot', 'wins', 'no-fall-back'], $this->now);
        $this->states()->setHealth($this->playerId, 8, $this->now);
        $this->startRifleman();

        // Take cover: the rifleman misses (it needs 40 or less). The steady shot hits for 11 (94, where
        // a plain one needs 93 or less), then the rifleman hits for 10, and the player is down.
        $this->dice->then(90);
        $this->patrols()->move($this->playerId, 1, 0, Move::TakeCover, $this->now);
        $this->dice->then(94, 100, 1, 100);
        $lost = $this->patrols()->move($this->playerId, 1, 1, Move::Attack, $this->now);

        self::assertSame(PatrolStatus::Lost, $lost->status);
        self::assertSame(['steady-shot'], $lost->board->finished);
        self::assertSame(['steady-shot' => 1], $this->progress(), 'A loss counts no win.');
        self::assertSame(-50, $lost->changes->supplies);
        self::assertSame(10, $this->state()->supplies, 'The loss took what was carried, then the job paid.');
        self::assertTrue($this->state()->outUntilReset);
    }

    public function testAFallBackCountsNoWin(): void
    {
        $this->store()->setBoard($this->playerId, ['wins', 'riflemen', 'no-fall-back'], $this->now);
        $this->startRifleman();

        // Away on the first try.
        $this->dice->then(60);
        self::assertSame(PatrolStatus::FellBack, $this->patrols()->move($this->playerId, 1, 0, Move::FallBack, $this->now)->status);
        self::assertSame([], $this->progress());
    }

    public function testAnEventCountsAndAFightFromAnEventCountsLikeAnyFight(): void
    {
        $this->store()->setBoard($this->playerId, ['events', 'scouts', 'corredor-wins'], $this->now);

        $this->startEvent('neighbor');
        $done = $this->patrols()->choose($this->playerId, 1, 'move-on', $this->now);
        self::assertSame(PatrolStatus::Done, $done->status);
        self::assertSame(['events'], $done->board->finished, 'One event finishes the job.');
        self::assertSame(['events' => 1], $this->progress());
        $this->assertPatrolRefused(Refusal::ChoiceStale, fn () => $this->patrols()->choose($this->playerId, 1, 'move-on', $this->now));
        self::assertSame(['events' => 1], $this->progress(), 'A resent choice counts nothing.');

        // An event that turns into a fight ends as a fight: no event, but the win counts.
        $this->startEvent('halcon-bridge', 1);
        $this->dice->then(self::SEED);
        $this->patrols()->choose($this->playerId, 2, 'take-him', $this->now);
        self::assertSame(['events' => 1], $this->progress());
        $this->dice->then(1, 125, 90, 1, 125, self::NO_DROP);
        $won = $this->patrols()->move($this->playerId, 2, 0, Move::FightItOut, $this->now);

        self::assertSame(PatrolStatus::Won, $won->status);
        self::assertSame(['scouts', 'corredor-wins'], $won->board->finished, 'A win over El Corredor\'s scout.');
        self::assertSame(['corredor-wins' => 1, 'events' => 1, 'scouts' => 1], $this->progress());
    }

    public function testAStoryEventCountsAsAnEvent(): void
    {
        $this->playerId = $this->makePlayer('cy@example.com', name: 'Cy', story: StoryStart::Night)->id;
        $this->store()->setBoard($this->playerId, ['events', 'riflemen', 'scouts'], $this->now);

        // The event roll, the share, then the open set's first event.
        $this->dice->then(1, 1, 0);
        $patrol = $this->patrols()->start($this->playerId, 0, Risk::Patrol, $this->now);
        self::assertTrue($patrol->story);
        $this->patrols()->choose($this->playerId, 1, 'first', $this->now);

        self::assertSame(['events' => 1], $this->progress());
    }

    public function testTheGuidedFightOfInvasionNightCountsForNothing(): void
    {
        $this->playerId = $this->makePlayer('cy@example.com', name: 'Cy', story: StoryStart::Night)->id;
        $this->store()->setBoard($this->playerId, ['wins', 'aimed-shot', 'steady-shot'], $this->now);
        $night = $this->night();

        $story = $this->stories()->current($this->playerId);
        while (!$story->nightDone) {
            $fight = $story->nightFight;
            $move = $fight === null ? null : $night->guidedFight()->asks($fight);
            $story = $fight !== null && $move !== null
                ? $night->move($this->playerId, $story->serial, $fight->round, $move, $this->now)
                : $night->next($this->playerId, $story->serial, $story->nightStep, $this->now);
        }

        self::assertSame([], $this->progress());
        self::assertSame(50, $this->state()->supplies);
    }

    public function testTheStashJobCountsWhatGoesInLessWhatComesOutAndPaysOnce(): void
    {
        $this->store()->setBoard($this->playerId, ['stash', 'riflemen', 'scouts'], $this->now);
        $this->carry(150);

        $this->stash()->stash($this->playerId, 150, 0, 60, $this->now);
        self::assertSame(['stash' => 60], $this->progress());
        $this->stash()->takeOut($this->playerId, 90, 60, 20, $this->now);
        self::assertSame(['stash' => 40], $this->progress(), 'A take-out counts against it.');

        // A resent form, like a double tap, moves and counts nothing.
        $this->assertTownRefused(fn () => $this->stash()->takeOut($this->playerId, 90, 60, 20, $this->now));
        self::assertSame(['stash' => 40], $this->progress());

        $move = $this->stash()->stash($this->playerId, 110, 40, 70, $this->now);
        self::assertSame(['stash'], $move->board->finished);
        self::assertSame(10, $move->board->pay);
        self::assertSame([50, 110], [$move->state->supplies, $move->state->stashed], 'The pay lands in carried supplies, after the move.');
        self::assertSame([50, 110], [$this->state()->supplies, $this->state()->stashed]);

        // Done is done: a take-out now takes nothing back.
        $after = $this->stash()->takeOut($this->playerId, 50, 110, 100, $this->now);
        self::assertTrue($after->board->isNothing());
        self::assertSame(['stash'], $this->board()->done);
        self::assertSame(100, $this->board()->progress('stash'));
    }

    public function testATakeOutBeforeAnyStashNeverPutsTheJobBelowZero(): void
    {
        $this->states()->setStashed($this->playerId, 40, $this->now);
        $this->store()->setBoard($this->playerId, ['stash', 'riflemen', 'scouts'], $this->now);

        $this->stash()->takeOut($this->playerId, 50, 40, 30, $this->now);
        self::assertSame(0, $this->board()->progress('stash'));
        $this->stash()->stash($this->playerId, 80, 10, 25, $this->now);
        self::assertSame(25, $this->board()->progress('stash'));
    }

    // Full boards and second winds ----------------------------------------------------------------

    public function testEveryTenthFullBoardGivesASecondWindAndHoldingTwoGivesNothing(): void
    {
        $boards = $this->store();
        $boards->setFullBoards($this->playerId, 4, $this->now);
        self::assertNull($this->finishBoard(['riflemen', 'scouts', 'wins']), 'The fifth gives none (decision 61).');
        self::assertSame([5, 0], [$this->board()->fullBoards, $this->board()->secondWinds]);
        $boards->setFullBoards($this->playerId, 8, $this->now);
        $this->finishBoard(['russia-wins', 'corredor-wins', 'no-fall-back']);
        self::assertSame([9, 0], [$this->board()->fullBoards, $this->board()->secondWinds]);

        // The tenth: a second wind, with the board's line.
        $news = $this->finishBoard(['events', 'stash', 'aimed-shot']);
        self::assertSame(WindNews::FromBoard, $news);
        self::assertSame([10, 1], [$this->board()->fullBoards, $this->board()->secondWinds]);
        self::assertStringContainsString('"full_boards":10,"second_wind":"board","second_winds":1', $this->log());

        // Holding two, the twentieth gives nothing, and the count goes on.
        self::assertSame(WindNews::FromBoard, $boards->giveWindAs($this->playerId, WindNews::FromBoard, $this->now));
        $boards->setFullBoards($this->playerId, 19, $this->now);
        self::assertSame(WindNews::HoldingTwo, $this->finishBoard(['no-bandage', 'steady-shot', 'other-wins']));
        self::assertSame([20, 2], [$this->board()->fullBoards, $this->board()->secondWinds]);
        self::assertNull($this->finishBoard(['riflemen', 'scouts', 'corredor-wins']), 'The twenty-first gives none.');
        self::assertSame(21, $this->board()->fullBoards);
    }

    public function testABossWinGivesASecondWindWithItsOwnNews(): void
    {
        $boards = $this->store();

        self::assertSame(WindNews::FromBoss, $boards->giveWindAs($this->playerId, WindNews::FromBoss, $this->now));
        self::assertSame(WindNews::FromBoss, $boards->giveWindAs($this->playerId, WindNews::FromBoss, $this->now));
        self::assertSame(WindNews::HoldingTwo, $boards->giveWindAs($this->playerId, WindNews::FromBoss, $this->now));
        self::assertSame(2, $this->board()->secondWinds);
        self::assertSame(0, $this->board()->fullBoards, 'A boss win is not a full board.');
        self::assertStringContainsString('Second wind from a boss {"player_id":' . $this->playerId . ',"second_wind":"boss","second_winds":1}', $this->log());
    }

    public function testASecondWindPutsAPlayerWhoLostBackOnTheirFeetAtHalfHealth(): void
    {
        $this->store()->giveWindAs($this->playerId, WindNews::FromBoard, $this->now);
        $this->assertWindRefused(SecondWindRefusal::NotOut, fn () => $this->secondWinds()->use($this->playerId, '2026-12-03', 1, $this->now));

        $this->lose();
        $state = $this->secondWinds()->use($this->playerId, '2026-12-03', 1, $this->now);

        self::assertSame(50, $state->health, 'Half of full health.');
        self::assertFalse($state->outUntilReset);
        self::assertSame(0, $state->supplies, 'Carried supplies stay lost.');
        self::assertSame([50, false, 0], [$this->state()->health, $this->state()->outUntilReset, $this->state()->supplies]);
        self::assertSame(0, $this->board()->secondWinds);
        self::assertTrue($this->board()->usedWindToday());
        self::assertSame(14, $this->state()->patrolsLeft);
        self::assertNull($this->patrols()->blocked($this->state(), $this->patrols()->latest($this->playerId), $this->stories()->current($this->playerId)), 'The next patrol can start.');
        self::assertStringContainsString('Second wind used {"player_id":' . $this->playerId . ',"game_day":"2026-12-03","health":50,"second_winds":0}', $this->log());

        // A double tap finds the page out of date and uses nothing.
        $this->assertWindRefused(SecondWindRefusal::Stale, fn () => $this->secondWinds()->use($this->playerId, '2026-12-03', 1, $this->now));
        self::assertSame(50, $this->state()->health);
    }

    public function testOneADay(): void
    {
        $boards = $this->store();
        $boards->giveWindAs($this->playerId, WindNews::FromBoard, $this->now);
        $boards->giveWindAs($this->playerId, WindNews::FromBoard, $this->now);
        $this->lose();
        $this->secondWinds()->use($this->playerId, '2026-12-03', 2, $this->now);

        $this->lose(1);
        $this->assertWindRefused(SecondWindRefusal::UsedToday, fn () => $this->secondWinds()->use($this->playerId, '2026-12-03', 1, $this->now));
        $this->assertWindRefused(SecondWindRefusal::UsedToday, fn () => $this->secondWinds()->use($this->playerId, '2026-12-03', 2, $this->now), 'Even from an old page.');
        self::assertSame([0, true, 1], [$this->state()->health, $this->state()->outUntilReset, $this->board()->secondWinds]);

        // The dev tools clear "used today".
        $boards->clearWindUsed($this->playerId, $this->now);
        self::assertSame(50, $this->secondWinds()->use($this->playerId, '2026-12-03', 1, $this->now)->health);

        // A new day is a new day.
        $this->now = new \DateTimeImmutable('2026-12-04 09:00:00', new \DateTimeZone('UTC')); // 0400 EST
        self::assertFalse($this->board()->usedWindToday());
    }

    public function testAFormForAnotherDayOrOtherSecondWindsUsesNothing(): void
    {
        $this->assertWindRefused(SecondWindRefusal::Stale, fn () => $this->secondWinds()->use($this->playerId, '2026-12-03', 1, $this->now));
        $this->lose();
        $this->assertWindRefused(SecondWindRefusal::NoneHeld, fn () => $this->secondWinds()->use($this->playerId, '2026-12-03', 0, $this->now));

        $this->store()->giveWindAs($this->playerId, WindNews::FromBoard, $this->now);
        $this->assertWindRefused(SecondWindRefusal::Stale, fn () => $this->secondWinds()->use($this->playerId, '2026-12-02', 1, $this->now));
        $this->assertWindRefused(SecondWindRefusal::Stale, fn () => $this->secondWinds()->use($this->playerId, '2026-12-03', 2, $this->now));
        self::assertSame([0, true, 1], [$this->state()->health, $this->state()->outUntilReset, $this->board()->secondWinds]);
    }

    // Helpers --------------------------------------------------------------------------------------

    /**
     * Finish each of these jobs with the dev tools, on a board set to them. Returns what the last one
     * did about a second wind.
     *
     * @param list<string> $jobs
     */
    private function finishBoard(array $jobs): ?WindNews
    {
        $boards = $this->store();
        $boards->setBoard($this->playerId, $jobs, $this->now);
        $wind = null;
        foreach ($jobs as $job) {
            $wind = $boards->finishJob($this->playerId, $job, $this->now)->wind;
        }
        self::assertTrue($this->board()->isFull());

        return $wind;
    }

    /**
     * Start a Patrol that runs into the motor rifleman, then win it in three hits.
     */
    private function winRifleman(int $serial = 0): Patrol
    {
        $this->startRifleman($serial);
        $this->dice->then(1, 125, 90, 1, 125, 90, 1, 125, self::NO_DROP);
        $won = $this->patrols()->move($this->playerId, $serial + 1, 0, Move::FightItOut, $this->now);
        self::assertSame(PatrolStatus::Won, $won->status);

        return $won;
    }

    private function startRifleman(int $serial = 0): void
    {
        $this->dice->then(100, self::RIFLEMAN_ON_PATROL, 1, 0, self::SEED);
        self::assertSame('motor-rifleman', $this->patrols()->start($this->playerId, $serial, Risk::Patrol, $this->now)->fight?->enemyId);
    }

    /**
     * Lose a fight to the motor rifleman, from 8 health: a miss, then its hit for 10.
     */
    private function lose(int $serial = 0): void
    {
        $this->states()->setHealth($this->playerId, 8, $this->now);
        $this->startRifleman($serial);
        $this->dice->then(94, 1, 100);
        self::assertSame(PatrolStatus::Lost, $this->patrols()->move($this->playerId, $serial + 1, 0, Move::Attack, $this->now)->status);
        self::assertTrue($this->state()->outUntilReset);
    }

    private function startEvent(string $eventId, int $serial = 0): void
    {
        $index = array_search($eventId, array_keys(Catalog::load(self::ROOT . '/config')->events()), true);
        self::assertIsInt($index);
        $this->dice->then(1, $index);
        self::assertSame($eventId, $this->patrols()->start($this->playerId, $serial, Risk::Patrol, $this->now)->eventId);
    }

    /**
     * @param \Closure(): mixed $action
     */
    private function assertPatrolRefused(Refusal $refusal, \Closure $action): void
    {
        try {
            $action();
            self::fail('Expected the refusal ' . $refusal->name);
        } catch (PatrolRefused $exception) {
            self::assertSame($refusal, $exception->refusal);
        }
    }

    /**
     * @param \Closure(): mixed $action
     */
    private function assertWindRefused(SecondWindRefusal $refusal, \Closure $action, string $message = ''): void
    {
        try {
            $action();
            self::fail('Expected the refusal ' . $refusal->name . ' ' . $message);
        } catch (SecondWindRefused $exception) {
            self::assertSame($refusal, $exception->refusal, $message);
        }
    }

    /**
     * @param \Closure(): mixed $action
     */
    private function assertTownRefused(\Closure $action): void
    {
        try {
            $action();
            self::fail('Expected a refusal.');
        } catch (TownRefused $exception) {
            self::assertTrue($exception->refusal->isStale());
        }
    }

    /**
     * The day's progress on each job, by id in alphabetical order.
     *
     * @return array<string, int>
     */
    private function progress(): array
    {
        $progress = $this->board()->progress;
        ksort($progress);

        return $progress;
    }

    private function board(): PlayerBoard
    {
        return $this->store()->current($this->playerId, $this->state()->gameDay);
    }

    private function store(): Boards
    {
        return $this->boards($this->states(), $this->balance());
    }

    private function secondWinds(): SecondWinds
    {
        return new SecondWinds($this->db, $this->states(), $this->patrols(), $this->store(), $this->logger);
    }

    private function stash(): Stash
    {
        return new Stash($this->db, $this->states(), $this->patrols(), $this->store(), $this->logger);
    }

    private function patrols(): Patrols
    {
        $balance = $this->balance();

        return new Patrols(
            $this->db,
            $this->states(),
            Catalog::load(self::ROOT . '/config'),
            PatrolRules::fromBalance($balance),
            new Combat(CombatRules::fromBalance($balance), $this->dice),
            $this->dice,
            $this->logger,
            $this->stories($balance),
            $this->store(),
        );
    }

    private function night(): InvasionNight
    {
        $catalog = Catalog::load(self::ROOT . '/config');
        $plan = $catalog->story()->night;
        self::assertNotNull($plan);

        return new InvasionNight(
            $this->db,
            $this->stories(),
            $this->states(),
            $catalog,
            GuidedFight::from($plan, $this->stories()->rules(), CombatRules::fromBalance($this->balance())),
            count((new ContentLoader(self::ROOT . '/content-sample'))->cards($plan->cards)['cards']),
            $this->logger,
        );
    }

    private function states(): PlayerStates
    {
        return new PlayerStates($this->db, $this->clock, $this->balance(), Catalog::load(self::ROOT . '/config'));
    }

    private function state(): PlayerState
    {
        return $this->states()->current($this->playerId, $this->now);
    }

    private function balance(): Balance
    {
        return Balance::load(self::ROOT . '/config/balance.php');
    }

    /**
     * Set the supplies the player carries, as a patrol would.
     */
    private function carry(int $supplies): void
    {
        $states = $this->states();
        $this->db->transaction(function () use ($states, $supplies): void {
            $states->save($states->lock($this->playerId, $this->now)->with(supplies: $supplies), $this->now);
        });
    }

    private function log(): string
    {
        $log = is_file($this->logger->path()) ? file_get_contents($this->logger->path()) : false;

        return $log === false ? '' : $log;
    }
}
