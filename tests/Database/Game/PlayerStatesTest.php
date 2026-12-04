<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Game;

use FreeCountry\Balance\Balance;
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

    public function testCarriedSuppliesStayCarriedThroughTheReset(): void
    {
        $this->spendTheDay();
        $carried = $this->current()->supplies;

        $this->at('2026-12-04 09:00:00');

        self::assertSame($carried, $this->current()->supplies);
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
            default => $this->states()->setLevel($this->playerId, $value, $this->now),
        };
    }

    public function testLoweringALimitNeverShowsMoreThanFull(): void
    {
        $this->states()->setLevel($this->playerId, 10, $this->now);

        $lower = new Balance(['player' => ['max_health' => 60, 'max_level' => 5], 'patrol' => ['per_day' => 12]]);
        $state = (new PlayerStates($this->db, $this->clock, $lower))->current($this->playerId, $this->now);

        self::assertSame(60, $state->health);
        self::assertSame(60, $state->maxHealth);
        self::assertSame(12, $state->patrolsLeft);
        self::assertSame(12, $state->patrolsPerDay);
        self::assertSame(5, $state->level);
    }

    public function testEachPlayerHasTheirOwnDay(): void
    {
        $other = $this->makePlayer('bea@example.com', name: 'Bea')->id;
        $this->spendTheDay();

        self::assertFresh($this->states()->current($other, $this->now));
    }

    private function states(): PlayerStates
    {
        return new PlayerStates($this->db, $this->clock, $this->balance);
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
     * Hurt, out of patrols, out until 0400, carrying more, and level 3.
     */
    private function spendTheDay(): void
    {
        $states = $this->states();
        $states->setHealth($this->playerId, 1, $this->now);
        $states->setPatrolsLeft($this->playerId, 0, $this->now);
        $states->setOutUntilReset($this->playerId, true, $this->now);
        $states->addSupplies($this->playerId, 20, $this->now);
        $states->setLevel($this->playerId, 3, $this->now);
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
