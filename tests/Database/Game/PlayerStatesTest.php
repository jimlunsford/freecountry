<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Game;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Support\Time;
use FreeCountry\Tests\Support\AccountTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The game day and the 0400 reset. The test clock starts at 1000 EST on Dec 3, 2026.
 */
final class PlayerStatesTest extends AccountTestCase
{
    private Balance $balance;

    private int $playerId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->balance = Balance::load(self::ROOT . '/config/balance.php');
        $this->playerId = $this->makePlayer()->id;
    }

    public function testANewPlayerStartsTheDayFresh(): void
    {
        $state = $this->current();

        self::assertSame('2026-12-03', $state->gameDay);
        self::assertSame(0, $state->dayOffset);
        self::assertSame(1, $state->level);
        self::assertSame($this->balance->int('player.max_health'), $state->health);
        self::assertSame($this->balance->int('player.max_health'), $state->maxHealth);
        self::assertSame($this->balance->int('economy.starting_supplies'), $state->supplies);
        self::assertSame(15, $state->patrolsLeft);
        self::assertSame(15, $state->patrolsPerDay);
        self::assertFalse($state->outUntilReset);
        self::assertSame(1, $this->rows('player_state'));
    }

    public function testTheDayHoldsUntil0400AndThenResets(): void
    {
        $this->spendTheDay();

        $this->at('2026-12-04 08:59:59'); // 0359:59 EST
        $state = $this->current();
        self::assertSame('2026-12-03', $state->gameDay);
        self::assertSpent($state);

        $this->at('2026-12-04 09:00:00'); // 0400 EST
        $state = $this->current();
        self::assertSame('2026-12-04', $state->gameDay);
        self::assertFresh($state);
        self::assertSame(3, $state->level, 'The level stays.');
    }

    public function testSuppliesStayCarriedAndStashedThroughTheReset(): void
    {
        $this->spendTheDay();
        $this->states()->setStashed($this->playerId, 30, $this->now);
        $carried = $this->current()->supplies;

        $this->at('2026-12-04 09:00:00');

        self::assertSame($carried, $this->current()->supplies);
        self::assertSame(30, $this->current()->stashed);
    }

    public function testASecondVisitTheSameDayChangesNothing(): void
    {
        $this->spendTheDay();

        $this->at('2026-12-04 08:00:00'); // 0300 EST, the same game day
        self::assertSpent($this->current());
        self::assertSpent($this->current());
    }

    public function testTheResetComesAt0400OnTheDayTheClocksSpringForward(): void
    {
        $this->at('2026-03-07 15:00:00');
        $this->spendTheDay();

        $this->at('2026-03-08 07:59:59'); // 0359:59 EDT, 23 hours into the game day
        self::assertSame('2026-03-07', $this->current()->gameDay);
        self::assertSpent($this->current());

        $this->at('2026-03-08 08:00:00'); // 0400 EDT
        self::assertSame('2026-03-08', $this->current()->gameDay);
        self::assertFresh($this->current());
    }

    public function testTheResetComesAt0400OnTheDayTheClocksFallBack(): void
    {
        $this->at('2026-10-31 15:00:00');
        $this->spendTheDay();

        $this->at('2026-11-01 08:00:00'); // 0300 EST, 24 hours in: one more hour to go
        self::assertSame('2026-10-31', $this->current()->gameDay);
        self::assertSpent($this->current());

        $this->at('2026-11-01 09:00:00'); // 0400 EST, 25 hours in
        self::assertSame('2026-11-01', $this->current()->gameDay);
        self::assertFresh($this->current());
    }

    public function testAPlayerWhoSkipsSeveralDaysStartsTodayFresh(): void
    {
        $this->spendTheDay();
        $carried = $this->current()->supplies;

        $this->at('2026-12-09 03:00:00'); // 2200 EST on Dec 8, six game days later
        $state = $this->current();
        self::assertSame('2026-12-08', $state->gameDay);
        self::assertFresh($state);
        self::assertSame($carried, $state->supplies);

        $this->states()->setPatrolsLeft($this->playerId, 2, $this->now);
        $this->at('2026-12-09 08:59:00'); // 0359 EST, still Dec 8's game day
        self::assertSame(2, $this->current()->patrolsLeft, 'It rolled over once, not once a day missed.');
    }

    public function testAPlayerFirstSeenBefore0400StartsInTheDayBefore(): void
    {
        $this->at('2026-12-03 07:30:00'); // 0230 EST

        self::assertSame('2026-12-02', $this->current()->gameDay);
    }

    public function testJumpingRollsTheDayOverNowAndTheClockKeepsResetting(): void
    {
        $this->spendTheDay();

        $state = $this->states()->jumpToNextDay($this->playerId, $this->now);
        self::assertSame('2026-12-04', $state->gameDay);
        self::assertSame(1, $state->dayOffset);
        self::assertFresh($state);

        $this->states()->setPatrolsLeft($this->playerId, 1, $this->now);
        $this->at('2026-12-04 08:59:00'); // 0359 EST on Dec 4
        self::assertSame(1, $this->current()->patrolsLeft, 'No reset before 0400.');

        $this->at('2026-12-04 09:00:00'); // 0400 EST on Dec 4
        $state = $this->current();
        self::assertSame('2026-12-05', $state->gameDay, 'Still one day ahead of the clock.');
        self::assertFresh($state);
    }

    public function testBackToTheClockUndoesTheJumpsAndKeepsTheDay(): void
    {
        $this->states()->jumpToNextDay($this->playerId, $this->now);
        $this->states()->jumpToNextDay($this->playerId, $this->now);
        $this->spendTheDay();

        $state = $this->states()->backToTheClock($this->playerId, $this->now);
        self::assertSame('2026-12-03', $state->gameDay);
        self::assertSame(0, $state->dayOffset);
        self::assertSpent($state);

        $this->at('2026-12-04 09:00:00');
        self::assertSame('2026-12-04', $this->current()->gameDay);
        self::assertFresh($this->current());
    }

    public function testAFightLeftOpenKeepsItsHealthThroughTheReset(): void
    {
        $this->spendTheDay();
        $this->patrolIs('fight');

        $this->at('2026-12-04 09:00:00'); // 0400 EST
        $state = $this->current();
        self::assertSame('2026-12-04', $state->gameDay);
        self::assertSame(1, $state->health, 'Waiting for the reset never heals a fight.');
        self::assertSame($state->patrolsPerDay, $state->patrolsLeft);
        self::assertFalse($state->outUntilReset);

        $this->patrolIs('won');
        $this->at('2026-12-05 09:00:00');
        self::assertFresh($this->current());
    }

    public function testAJumpKeepsHealthWhileAFightIsOpen(): void
    {
        $this->spendTheDay();
        $this->patrolIs('fight');

        $state = $this->states()->jumpToNextDay($this->playerId, $this->now);
        self::assertSame('2026-12-04', $state->gameDay);
        self::assertSame(1, $state->health);
        self::assertSame($state->patrolsPerDay, $state->patrolsLeft);
        self::assertFalse($state->outUntilReset);

        foreach (['event', 'done', 'won', 'lost', 'fell-back'] as $status) {
            $this->states()->setHealth($this->playerId, 1, $this->now);
            $this->patrolIs($status);
            self::assertFresh($this->states()->jumpToNextDay($this->playerId, $this->now), $status);
        }
    }

    public function testXpIsSavedAndStaysThroughTheReset(): void
    {
        $states = $this->states();
        self::assertSame(0, $this->current()->xp);

        $this->db->transaction(function () use ($states): void {
            $state = $states->lock($this->playerId, $this->now);
            $states->save($state->with(xp: $state->xp + 45), $this->now);
        });
        self::assertSame(45, $this->current()->xp);

        $this->at('2026-12-04 09:00:00');
        self::assertSame(45, $this->current()->xp);
    }

    public function testTheDevToolsSetEachValue(): void
    {
        $states = $this->states();

        self::assertSame(0, $states->setHealth($this->playerId, 0, $this->now)->health);
        self::assertSame(100, $states->setHealth($this->playerId, 100, $this->now)->health);
        self::assertSame(75, $states->addSupplies($this->playerId, 25, $this->now)->supplies);
        self::assertSame(30, $states->setStashed($this->playerId, 30, $this->now)->stashed);
        self::assertSame(0, $states->setStashed($this->playerId, 0, $this->now)->stashed);
        self::assertSame(75, $this->current()->supplies, 'Setting the stash leaves carried supplies alone.');
        self::assertSame(0, $states->setPatrolsLeft($this->playerId, 0, $this->now)->patrolsLeft);
        self::assertSame(10, $states->setLevel($this->playerId, 10, $this->now)->level);
        self::assertTrue($states->setOutUntilReset($this->playerId, true, $this->now)->outUntilReset);
        self::assertFalse($states->setOutUntilReset($this->playerId, false, $this->now)->outUntilReset);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function outOfRange(): iterable
    {
        yield 'health below 0' => ['setHealth', -1, 'Health must be 0 to 100.'];
        yield 'health above full' => ['setHealth', 101, 'Health must be 0 to 100.'];
        yield 'no supplies' => ['addSupplies', 0, 'Supplies must be 1 to'];
        yield 'patrols below 0' => ['setPatrolsLeft', -1, 'Patrols left must be 0 to 15.'];
        yield 'patrols above the day' => ['setPatrolsLeft', 16, 'Patrols left must be 0 to 15.'];
        yield 'level 0' => ['setLevel', 0, 'Level must be 1 to 10.'];
        yield 'level above the cap' => ['setLevel', 11, 'Level must be 1 to 10.'];
        yield 'a stash below 0' => ['setStashed', -1, 'Stashed supplies must be 0 to 4294967295.'];
        yield 'no time' => ['letTimePass', 0, 'Minutes must be 1 to 240.'];
        yield 'more time than empty to full' => ['letTimePass', 241, 'Minutes must be 1 to 240.'];
    }

    #[DataProvider('outOfRange')]
    public function testTheDevToolsRefuseValuesOutOfRange(string $tool, int $value, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        match ($tool) {
            'setHealth' => $this->states()->setHealth($this->playerId, $value, $this->now),
            'addSupplies' => $this->states()->addSupplies($this->playerId, $value, $this->now),
            'setPatrolsLeft' => $this->states()->setPatrolsLeft($this->playerId, $value, $this->now),
            'setStashed' => $this->states()->setStashed($this->playerId, $value, $this->now),
            'letTimePass' => $this->states()->letTimePass($this->playerId, $value, $this->now),
            default => $this->states()->setLevel($this->playerId, $value, $this->now),
        };
    }

    public function testLoweringALimitNeverShowsMoreThanFull(): void
    {
        $this->states()->setLevel($this->playerId, 10, $this->now);

        // The real balance file, with a lower full health, a level cap of 5 and fewer patrols.
        // Every gear level must be at or under the cap, so each one is halved, rounded up: the
        // tiers come in at levels 1 to 5, and the boss gear at 4 and 5.
        $settings = [];
        foreach (['clock', 'patrol', 'player', 'levels', 'gear', 'backgrounds', 'combat', 'enemies', 'enemy_growth', 'economy', 'events', 'healing'] as $section) {
            $settings[$section] = $this->balance->array($section);
        }
        $settings['player']['max_health'] = 60;
        $settings['player']['max_level'] = 5;
        $settings['levels']['xp'] = array_slice($this->balance->array('levels.xp'), 0, 5, true);
        $settings['gear'] = $this->halveGearLevels();
        $settings['patrol']['per_day'] = 12;
        $state = (new PlayerStates($this->db, $this->clock, new Balance($settings), Catalog::load(self::ROOT . '/config')))->current($this->playerId, $this->now);

        // Level 5 adds 40 health to the lower 60.
        self::assertSame(100, $state->health);
        self::assertSame(100, $state->maxHealth);
        self::assertSame(12, $state->patrolsLeft);
        self::assertSame(12, $state->patrolsPerDay);
        self::assertSame(5, $state->level);
        self::assertSame($this->balance->int('levels.xp.10'), $state->xp, 'XP past the cap keeps counting.');
    }

    public function testHealthComesBackOnItsOwnAtTheBalanceFilesRate(): void
    {
        $this->states()->setHealth($this->playerId, 40, $this->now);

        $this->advance(60 * 60);
        self::assertSame(65, $this->current()->health, 'A quarter of full health an hour: empty to full in 240 minutes.');
        $this->advance(60 * 60);
        self::assertSame(90, $this->current()->health);
        $this->advance(60 * 60);
        self::assertSame(100, $this->current()->health, 'Never more than full.');
        self::assertSame(40, $this->storedHealth(), 'Reading stores nothing.');
    }

    public function testASaveStoresTheHealthThatCameBackAndKeepsThePartOfAPointOnItsWay(): void
    {
        $this->states()->setHealth($this->playerId, 40, $this->now);

        $this->advance(200);
        self::assertSame(41, $this->current()->health, 'A point every 144 seconds.');
        $this->saveWithoutChangingHealth();
        self::assertSame(41, $this->storedHealth());

        $this->advance(88);
        self::assertSame(42, $this->current()->health, 'The 56 seconds toward the next point still count after the save.');
    }

    public function testAChangeToHealthStartsTheHealingClockAgain(): void
    {
        $this->states()->setHealth($this->playerId, 40, $this->now);
        $this->advance(60 * 60);
        $this->changeHealth(-10);

        self::assertSame(55, $this->current()->health, '65 came back, less 10.');
        $this->advance(60 * 60);
        self::assertSame(80, $this->current()->health);
    }

    public function testNoHealthComesBackWhileAFightIsOpen(): void
    {
        $this->states()->setHealth($this->playerId, 40, $this->now);
        $this->patrolIs('fight');

        $this->advance(2 * 60 * 60);
        self::assertSame(40, $this->current()->health);

        // The fight's last move saves the day, which starts the clock again.
        $this->saveWithoutChangingHealth();
        $this->patrolIs('won');
        self::assertSame(40, $this->current()->health, 'The time in the fight never counts.');
        $this->advance(60 * 60);
        self::assertSame(65, $this->current()->health);
    }

    public function testNoHealthComesBackWhileOutUntil0400AndTheResetBringsFull(): void
    {
        $this->states()->setHealth($this->playerId, 40, $this->now);
        $this->advance(60 * 60);
        $this->states()->setOutUntilReset($this->playerId, true, $this->now);
        self::assertSame(65, $this->current()->health, 'What came back before the lock is kept.');

        $this->at('2026-12-04 08:59:00'); // 0359 EST
        self::assertSame(65, $this->current()->health);

        $this->at('2026-12-04 09:00:00'); // 0400 EST
        self::assertSame(100, $this->current()->health);
    }

    public function testHealthComesBackUpTo0400AndTheResetBringsFull(): void
    {
        $this->at('2026-12-04 08:00:00'); // 0300 EST, still the game day of Dec 3
        $this->states()->setHealth($this->playerId, 10, $this->now);

        $this->at('2026-12-04 08:59:00'); // 0359 EST, 59 minutes later
        self::assertSame(34, $this->current()->health);

        $this->at('2026-12-04 09:00:00'); // 0400 EST
        self::assertSame('2026-12-04', $this->current()->gameDay);
        self::assertSame(100, $this->current()->health);

        $this->states()->setHealth($this->playerId, 40, $this->now);
        $this->advance(60 * 60);
        self::assertSame(65, $this->current()->health, 'The new day heals at the same rate.');
    }

    public function testAFightOpenAcross0400GetsNoHealthBack(): void
    {
        $this->states()->setHealth($this->playerId, 30, $this->now);
        $this->patrolIs('fight');

        $this->at('2026-12-04 09:00:00'); // 0400 EST
        self::assertSame(30, $this->current()->health);
        $this->advance(60 * 60);
        self::assertSame(30, $this->current()->health);
    }

    public function testLettingTimePassShowsNaturalHealingWithoutTheWait(): void
    {
        $states = $this->states();
        $states->setHealth($this->playerId, 40, $this->now);

        self::assertSame(65, $states->letTimePass($this->playerId, 60, $this->now)->health);
        self::assertSame(100, $states->letTimePass($this->playerId, 240, $this->now)->health);
        self::assertSame(100, $states->letTimePass($this->playerId, 1, $this->now)->health, 'Full stays full.');
    }

    public function testLettingTimePassHealsNothingWhileOutOrInAFight(): void
    {
        $states = $this->states();
        $states->setHealth($this->playerId, 40, $this->now);

        $states->setOutUntilReset($this->playerId, true, $this->now);
        self::assertSame(40, $states->letTimePass($this->playerId, 120, $this->now)->health);
        $states->setOutUntilReset($this->playerId, false, $this->now);
        self::assertSame(40, $this->current()->health, 'Lifting the lock starts the clock again.');

        $this->patrolIs('fight');
        self::assertSame(40, $states->letTimePass($this->playerId, 120, $this->now)->health);
    }

    public function testAPlayerBackFromALossIsGreetedOnceOnTheirFirstDayBack(): void
    {
        $states = $this->states();
        $states->setOutUntilReset($this->playerId, true, $this->now);
        self::assertFalse($states->takeReturn($this->playerId, '2026-12-03'), 'Not back yet.');

        $this->at('2026-12-04 09:00:00'); // 0400 EST
        $day = $this->current()->gameDay;
        self::assertTrue($states->takeReturn($this->playerId, $day));
        self::assertFalse($states->takeReturn($this->playerId, $day), 'Once.');

        $this->at('2026-12-05 09:00:00');
        self::assertFalse($states->takeReturn($this->playerId, $this->current()->gameDay), 'Only the day after a loss.');
    }

    public function testTheGreetingIsOnlyForTheFirstDayBack(): void
    {
        $states = $this->states();
        $states->setOutUntilReset($this->playerId, true, $this->now);

        $this->at('2026-12-04 09:00:00');
        $this->current();
        $this->at('2026-12-05 09:00:00');

        self::assertFalse($states->takeReturn($this->playerId, $this->current()->gameDay));
    }

    public function testAJumpBringsAPlayerBackFromALossToo(): void
    {
        $states = $this->states();
        $states->setOutUntilReset($this->playerId, true, $this->now);

        $state = $states->jumpToNextDay($this->playerId, $this->now);

        self::assertFalse($state->outUntilReset);
        self::assertTrue($states->takeReturn($this->playerId, $state->gameDay));
    }

    public function testEachPlayerHasTheirOwnDay(): void
    {
        $other = $this->makePlayer('bea@example.com', name: 'Bea')->id;
        $this->spendTheDay();

        self::assertFresh($this->states()->current($other, $this->now));
    }

    /**
     * The real gear section, with every level halved and rounded up: tiers at levels 1 to 5, kit
     * grades at 1, 3 and 5 or 2 and 4, and the boss gear at 4 and 5.
     *
     * @return array<array-key, mixed>
     */
    private function halveGearLevels(): array
    {
        $halve = fn (string $key): int => (int) ceil($this->balance->int($key) / 2);

        $tiers = [];
        foreach (array_keys($this->balance->array('gear.tiers')) as $tier) {
            $tiers[$tier] = $this->balance->array("gear.tiers.{$tier}");
            $tiers[$tier]['level'] = $halve("gear.tiers.{$tier}.level");
        }
        $kit = [];
        foreach (array_keys($this->balance->array('gear.kit')) as $kind) {
            foreach (array_keys($this->balance->array("gear.kit.{$kind}")) as $grade) {
                $kit[$kind][$grade] = $this->balance->array("gear.kit.{$kind}.{$grade}");
                $kit[$kind][$grade]['level'] = $halve("gear.kit.{$kind}.{$grade}.level");
            }
        }
        $boss = [];
        foreach (array_keys($this->balance->array('gear.boss')) as $item) {
            $boss[$item] = $this->balance->array("gear.boss.{$item}");
            $boss[$item]['level'] = $halve("gear.boss.{$item}.level");
        }

        return ['tiers' => $tiers, 'kit' => $kit, 'boss' => $boss] + $this->balance->array('gear');
    }

    private function states(): PlayerStates
    {
        return new PlayerStates($this->db, $this->clock, $this->balance, Catalog::load(self::ROOT . '/config'));
    }

    private function current(): PlayerState
    {
        return $this->states()->current($this->playerId, $this->now);
    }

    private function at(string $utc): void
    {
        $this->now = new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
    }

    /**
     * Give the player a latest patrol with this status. The reset reads only the status, so the
     * rest of the row is the least the table takes.
     */
    private function patrolIs(string $status): void
    {
        $this->db->execute(
            'INSERT INTO patrols (player_id, serial, risk, status, started_at, updated_at) VALUES (?, 1, ?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE status = VALUES(status)',
            [$this->playerId, 'patrol', $status, Time::db($this->now), Time::db($this->now)],
        );
    }

    /**
     * Save the day with only the XP changed, as a patrol's move does: health that came back on its
     * own is stored.
     */
    private function saveWithoutChangingHealth(): void
    {
        $states = $this->states();
        $this->db->transaction(function () use ($states): void {
            $state = $states->lock($this->playerId, $this->now);
            $states->save($state->with(xp: $state->xp + 5), $this->now);
        });
    }

    private function changeHealth(int $by): void
    {
        $states = $this->states();
        $this->db->transaction(function () use ($states, $by): void {
            $state = $states->lock($this->playerId, $this->now);
            $states->save($state->with(health: $state->health + $by), $this->now);
        });
    }

    /**
     * Health as stored, before natural healing is added.
     */
    private function storedHealth(): int
    {
        $health = $this->db->fetchValue('SELECT health FROM player_state WHERE player_id = ?', [$this->playerId]);
        self::assertIsInt($health);

        return $health;
    }

    /**
     * Hurt, out of patrols, out until 0400, carrying more, and level 3.
     */
    private function spendTheDay(): void
    {
        $states = $this->states();
        $states->setLevel($this->playerId, 3, $this->now);
        $states->setHealth($this->playerId, 1, $this->now);
        $states->setPatrolsLeft($this->playerId, 0, $this->now);
        $states->setOutUntilReset($this->playerId, true, $this->now);
        $states->addSupplies($this->playerId, 20, $this->now);
    }

    private static function assertSpent(PlayerState $state): void
    {
        self::assertSame(1, $state->health);
        self::assertSame(0, $state->patrolsLeft);
        self::assertTrue($state->outUntilReset);
    }

    private static function assertFresh(PlayerState $state, string $message = ''): void
    {
        self::assertSame($state->maxHealth, $state->health, $message);
        self::assertSame($state->patrolsPerDay, $state->patrolsLeft, $message);
        self::assertFalse($state->outUntilReset, $message);
    }
}
