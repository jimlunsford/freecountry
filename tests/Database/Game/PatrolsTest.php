<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Game;

use FreeCountry\Account\Background;
use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\LogEntry;
use FreeCountry\Game\Combat\LogLine;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Patrol\LevelUp;
use FreeCountry\Game\Patrol\Patrol;
use FreeCountry\Game\Patrol\PatrolRefused;
use FreeCountry\Game\Patrol\PatrolRules;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\Patrol\PatrolStatus;
use FreeCountry\Game\Patrol\Refusal;
use FreeCountry\Game\Patrol\Risk;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Net\EventPosts;
use FreeCountry\Net\Posts;
use FreeCountry\Tests\Support\AccountTestCase;
use FreeCountry\Tests\Support\ScriptedDice;

/**
 * Patrols on the server: the patrol count, the lock, one fight at a time, a move that counts
 * once, and a fight left open across 0400. The dice are scripted, with the numbers in
 * config/balance.php. The test clock starts at 1000 EST on Dec 3, 2026.
 *
 * The fights used here:
 *   The motor rifleman: health 30. The player hits 93 percent of the time, for 13 at a swing of
 *   125. It hits back 89 percent of the time, for 10 at a swing of 100.
 *   The halcón: health 24. The player hits 95 percent of the time, for 14 at a swing of 125.
 *   It hits back 79 percent of the time.
 */
final class PatrolsTest extends AccountTestCase
{
    private const SEED = 4242;

    /** A win's last roll is for a drop: one in gear.drop_one_in drops. Anything but 1 drops nothing. */
    private const NO_DROP = 2;

    private ScriptedDice $dice;

    private int $playerId;

    /** Event posts on the net, for the tests of them: null leaves them out. */
    private ?EventPosts $eventPosts = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dice = new ScriptedDice();
        $this->playerId = $this->makePlayer()->id;
    }

    public function testAPatrolUsesOneOfTheDaysPatrolsWhateverItRunsInto(): void
    {
        $fight = $this->startFight(Risk::Patrol, 'motor-rifleman');

        self::assertSame(PatrolStatus::Fight, $fight->status);
        self::assertSame(1, $fight->serial);
        self::assertSame('motor-rifleman', $fight->fight?->enemyId);
        self::assertSame(self::SEED, $fight->fight->seed);
        self::assertSame(14, $this->state()->patrolsLeft);

        $this->dice->then(1, 125, 90, 1, 125, 90, 1, 125, self::NO_DROP);
        $this->patrols()->move($this->playerId, 1, 0, Move::FightItOut, $this->now);

        $event = $this->startEvent(Risk::Patrol, 'neighbor', serial: 1);
        self::assertSame(PatrolStatus::Event, $event->status);
        self::assertSame(2, $event->serial);
        self::assertSame(13, $this->state()->patrolsLeft, 'An event uses a patrol too.');
    }

    public function testNoPatrolWithoutPatrolsLeftWhileLockedOrWithNoHealth(): void
    {
        $states = $this->states();

        $states->setPatrolsLeft($this->playerId, 0, $this->now);
        $this->assertRefused(Refusal::NoPatrolsLeft, fn () => $this->patrols()->start($this->playerId, 0, Risk::Quiet, $this->now));

        $states->setPatrolsLeft($this->playerId, 15, $this->now);
        $states->setOutUntilReset($this->playerId, true, $this->now);
        $this->assertRefused(Refusal::OutUntilReset, fn () => $this->patrols()->start($this->playerId, 0, Risk::Quiet, $this->now));

        $states->setOutUntilReset($this->playerId, false, $this->now);
        $states->setHealth($this->playerId, 0, $this->now);
        $this->assertRefused(Refusal::NoHealth, fn () => $this->patrols()->start($this->playerId, 0, Risk::Quiet, $this->now));

        self::assertSame([], $this->dice->asked, 'Nothing was rolled.');
        self::assertNull($this->patrols()->latest($this->playerId));
        self::assertSame(15, $this->state()->patrolsLeft);
    }

    public function testNoPatrolWhileAFightOrAChoiceIsOpen(): void
    {
        $this->startFight(Risk::Patrol, 'motor-rifleman');

        $this->assertRefused(Refusal::FightOpen, fn () => $this->patrols()->start($this->playerId, 1, Risk::Quiet, $this->now));
        self::assertSame(14, $this->state()->patrolsLeft);

        $this->dice->then(1, 125, 90, 1, 125, 90, 1, 125, self::NO_DROP);
        $this->patrols()->move($this->playerId, 1, 0, Move::FightItOut, $this->now);
        $this->startEvent(Risk::Patrol, 'neighbor', serial: 1);

        $this->assertRefused(Refusal::EventOpen, fn () => $this->patrols()->start($this->playerId, 2, Risk::Quiet, $this->now));
        self::assertSame(13, $this->state()->patrolsLeft);
    }

    public function testADoubleTappedStartUsesOnePatrol(): void
    {
        $this->startFight(Risk::Patrol, 'motor-rifleman');

        // The same form again: it still says serial 0.
        $this->assertRefused(Refusal::PatrolStale, fn () => $this->patrols()->start($this->playerId, 0, Risk::Patrol, $this->now));
        self::assertSame(14, $this->state()->patrolsLeft);
        self::assertSame(0, $this->dice->left());
    }

    public function testAReloadShowsTheSameFight(): void
    {
        $started = $this->startFight(Risk::Patrol, 'motor-rifleman');
        $this->dice->then(1, 100, 1, 100);
        $this->patrols()->move($this->playerId, 1, 0, Move::Attack, $this->now);
        $rolls = count($this->dice->asked);

        $first = $this->patrols()->latest($this->playerId);
        $again = $this->patrols()->latest($this->playerId);

        self::assertNotNull($first);
        self::assertEquals($first, $again);
        self::assertSame(1, $first->fight?->round);
        self::assertSame($started->fight?->seed, $first->fight->seed);
        self::assertCount($rolls, $this->dice->asked, 'Reading a fight rolls nothing.');
    }

    public function testAMoveCountsOnceEvenFromTwoTabs(): void
    {
        $this->startFight(Risk::Patrol, 'motor-rifleman');
        $this->dice->then(1, 100, 1, 100);
        $played = $this->patrols()->move($this->playerId, 1, 0, Move::Attack, $this->now);
        $health = $this->state()->health;

        // The resent form, and another tab's form for the same round, are both for round 0.
        $this->assertRefused(Refusal::MoveStale, fn () => $this->patrols()->move($this->playerId, 1, 0, Move::Attack, $this->now));
        $this->assertRefused(Refusal::MoveStale, fn () => $this->patrols()->move($this->playerId, 1, 0, Move::FallBack, $this->now));
        $this->assertRefused(Refusal::MoveStale, fn () => $this->patrols()->move($this->playerId, 0, 1, Move::Attack, $this->now));

        self::assertEquals($played, $this->patrols()->latest($this->playerId));
        self::assertSame($health, $this->state()->health);
        self::assertSame(0, $this->dice->left());
    }

    public function testAMoveTheFightDoesNotAllowIsRefused(): void
    {
        $this->startFight(Risk::Patrol, 'motor-rifleman');

        $this->assertRefused(Refusal::MoveNotAllowed, fn () => $this->patrols()->move($this->playerId, 1, 0, Move::Bandage, $this->now));
        self::assertSame(0, $this->patrols()->latest($this->playerId)?->fight?->round);
    }

    public function testAWinPaysXpAndSuppliesAtTheRisksPay(): void
    {
        $this->startFight(Risk::Hunt, 'motor-rifleman');

        // Hit 13, the rifleman misses; hit 13, it hits for 10; hit 13 and it is down.
        $this->dice->then(1, 125, 90, 1, 125, 1, 100, 1, 125, self::NO_DROP);
        $won = $this->patrols()->move($this->playerId, 1, 0, Move::FightItOut, $this->now);

        self::assertSame(PatrolStatus::Won, $won->status);
        self::assertSame([30, 90, -10], [$won->changes->xp, $won->changes->supplies, $won->changes->health], 'A rifleman pays 15 XP and 45 supplies, doubled on a Hunt.');
        $state = $this->state();
        self::assertSame(30, $state->xp);
        self::assertSame(140, $state->supplies);
        self::assertSame(90, $state->health);
        self::assertNull($won->levelUp, 'Level 2 is at 100 XP.');
        self::assertSame(1, $state->level);
        self::assertStringContainsString('"result":"won"', $this->log());
    }

    public function testAWinThatCrossesAMarkLevelsUpAndHealthRisesByAsMuchAsFullHealth(): void
    {
        $this->states()->setXp($this->playerId, 99, $this->now);
        $this->startFight(Risk::Hunt, 'motor-rifleman');

        $this->dice->then(1, 125, 90, 1, 125, 1, 100, 1, 125, self::NO_DROP);
        $won = $this->patrols()->move($this->playerId, 1, 0, Move::FightItOut, $this->now);

        self::assertEquals(new LevelUp(1, 2), $won->levelUp);
        $state = $this->state();
        self::assertSame([2, 129], [$state->level, $state->xp]);
        self::assertSame(110, $state->maxHealth, 'Level 2 adds 10 to full health.');
        self::assertSame(100, $state->health, 'The 90 the fight left, and the same 10: a level-up is not a full heal.');
        self::assertSame([13, 7], [$state->stats->attack, $state->stats->defense], 'And 1 Attack and 1 Defense.');
        self::assertSame(-10, $won->changes->health, 'The result still shows what the fight did to health.');
        self::assertEquals(new LevelUp(1, 2), $this->patrols()->latest($this->playerId)?->levelUp, 'Stored for the result screen.');
        self::assertStringContainsString('"level_up":2', $this->log());
    }

    public function testAWinThatCrossesTwoMarksIsOneLevelUpToTheHigherLevel(): void
    {
        $balance = $this->closeMarks();
        $this->startFight(Risk::Hunt, 'motor-rifleman', balance: $balance);

        $this->dice->then(1, 125, 90, 1, 125, 1, 100, 1, 125, self::NO_DROP);
        $won = $this->patrols($balance)->move($this->playerId, 1, 0, Move::FightItOut, $this->now);

        self::assertEquals(new LevelUp(1, 3), $won->levelUp, 'One level-up, from 1 to 3.');
        $state = $this->states($balance)->current($this->playerId, $this->now);
        self::assertSame([3, 30], [$state->level, $state->xp]);
        self::assertSame(120, $state->maxHealth);
        self::assertSame(110, $state->health, 'The 90 the fight left, and 20 for two levels.');
    }

    public function testLevelsEarnedBeforeThisDeployComeQuietlyWithNoLevelUp(): void
    {
        // A win under the previous release: XP counted, the level stayed at 1, no level-up stored.
        $this->startFight(Risk::Hunt, 'motor-rifleman');
        $this->dice->then(1, 125, 90, 1, 125, 1, 100, 1, 125, self::NO_DROP);
        $this->patrols()->move($this->playerId, 1, 0, Move::FightItOut, $this->now);
        $this->db->execute('UPDATE player_state SET xp = 450, level = 1 WHERE player_id = ?', [$this->playerId]);
        $this->db->execute('UPDATE patrols SET level_from = NULL, level_to = NULL WHERE player_id = ?', [$this->playerId]);

        $state = $this->state();
        self::assertSame(3, $state->level, 'The level the XP earns.');
        self::assertSame(120, $state->maxHealth);
        self::assertSame(110, $state->health, 'Health rises with full health, as at any level-up.');
        self::assertNull($this->patrols()->latest($this->playerId)?->levelUp, 'No banner for it.');
        self::assertSame(3, $this->state()->level, 'Once.');
        self::assertSame(110, $this->state()->health, 'Health grows once too.');

        // The next mark brings a level-up from the level they have now.
        $this->states()->setXp($this->playerId, 999, $this->now);
        $this->startFight(Risk::Hunt, 'motor-rifleman', serial: 1);
        // At level 3 the rifleman has 39 health and hits 93 percent of the time. Hit 16, it
        // misses; hit 16, it misses; hit 16 and it is down.
        $this->dice->then(1, 125, 96, 1, 125, 96, 1, 125, self::NO_DROP);
        $won = $this->patrols()->move($this->playerId, 2, 0, Move::FightItOut, $this->now);

        self::assertSame(PatrolStatus::Won, $won->status);
        self::assertEquals(new LevelUp(3, 4), $won->levelUp);
    }

    public function testAWinThatCrossesAMarkPostsTheLevelUpOnTheNetOnce(): void
    {
        $picks = $this->postEvents();
        $this->states()->setXp($this->playerId, 99, $this->now);
        $this->startFight(Risk::Hunt, 'motor-rifleman');

        $this->dice->then(1, 125, 90, 1, 125, 1, 100, 1, 125, self::NO_DROP);
        $picks->then(7);
        $this->patrols()->move($this->playerId, 1, 0, Move::FightItOut, $this->now);

        self::assertSame([['level-up', 2]], $this->eventPosts($this->playerId), 'One post, with the level the banner shows.');
        self::assertSame([[0, EventPosts::PICK_MAX]], $picks->asked, 'One roll picks its line.');
        self::assertSame(7, $this->db->fetchValue('SELECT pick FROM net_posts WHERE player_id = ?', [$this->playerId]), 'Stored, so a reload shows the same line.');
        self::assertSame('', $this->db->fetchValue('SELECT body FROM net_posts WHERE player_id = ?', [$this->playerId]));

        // The resent form, a reload and the next read of the day post nothing more.
        $this->assertRefused(Refusal::MoveStale, fn () => $this->patrols()->move($this->playerId, 1, 0, Move::FightItOut, $this->now));
        $this->patrols()->latest($this->playerId);
        $this->state();
        self::assertCount(1, $this->eventPosts($this->playerId));
        self::assertSame(0, $picks->left());
    }

    public function testAWinThatCrossesTwoMarksPostsOnceWithTheHigherLevel(): void
    {
        $picks = $this->postEvents();
        $balance = $this->closeMarks();
        $this->startFight(Risk::Hunt, 'motor-rifleman', balance: $balance);

        $this->dice->then(1, 125, 90, 1, 125, 1, 100, 1, 125, self::NO_DROP);
        $picks->then(0);
        $this->patrols($balance)->move($this->playerId, 1, 0, Move::FightItOut, $this->now);

        self::assertSame([['level-up', 3]], $this->eventPosts($this->playerId));
        self::assertSame(0, $picks->left());
    }

    public function testAWinThatCrossesNoMarkAndALossPostNothing(): void
    {
        $picks = $this->postEvents();
        $this->startFight(Risk::Hunt, 'motor-rifleman');
        $this->dice->then(1, 125, 90, 1, 125, 1, 100, 1, 125, self::NO_DROP);
        $this->patrols()->move($this->playerId, 1, 0, Move::FightItOut, $this->now);

        $this->states()->setXp($this->playerId, 99, $this->now);
        $this->startFight(Risk::Hunt, 'motor-rifleman', serial: 1);
        // Every shot misses, and the rifleman hits at the top swing until the player is down.
        $this->dice->then(...array_merge(...array_fill(0, 10, [100, 1, 125])));
        $lost = $this->patrols()->move($this->playerId, 2, 0, Move::FightItOut, $this->now);

        self::assertSame(PatrolStatus::Lost, $lost->status);
        self::assertSame([], $this->eventPosts($this->playerId));
        self::assertSame([], $picks->asked, 'Nothing rolled for a post.');
    }

    public function testAPlayerWithEventPostsOffGetsNone(): void
    {
        $picks = $this->postEvents();
        (new Posts($this->db))->setEventPosts($this->playerId, false, $this->now);
        $this->states()->setXp($this->playerId, 99, $this->now);
        $this->startFight(Risk::Hunt, 'motor-rifleman');

        $this->dice->then(1, 125, 90, 1, 125, 1, 100, 1, 125, self::NO_DROP);
        $won = $this->patrols()->move($this->playerId, 1, 0, Move::FightItOut, $this->now);

        self::assertEquals(new LevelUp(1, 2), $won->levelUp, 'The level-up itself is the same.');
        self::assertSame([], $this->eventPosts($this->playerId));
        self::assertSame([], $picks->asked);
    }

    public function testLevelsFromBeforeThisDeployPostNothing(): void
    {
        $this->postEvents();
        // XP earned under an earlier release: the level comes quietly at the next read, with no banner.
        self::assertSame(1, $this->state()->level);
        $this->db->execute('UPDATE player_state SET xp = 450, level = 1 WHERE player_id = ?', [$this->playerId]);

        self::assertSame(3, $this->state()->level);
        self::assertSame([], $this->eventPosts($this->playerId));
    }

    public function testACopWhoMovesFirstKeepsItThroughAReloadAndTheEnemyWaitsInRoundOne(): void
    {
        $this->playerId = $this->makePlayer('cop@example.com', name: 'Rook', background: Background::Cop)->id;
        // After the seed, the cop's roll: 15 or less of first_move_percent 15 moves first.
        $fight = $this->startFight(Risk::Patrol, 'motor-rifleman', firstMoveRoll: 15);

        self::assertTrue($fight->fight?->firstMove);
        self::assertSame([LogLine::Contact, LogLine::CopFirst], array_map(static fn (LogEntry $entry): LogLine => $entry->line, $fight->fight->shownLog()));
        $stored = $this->db->fetchValue('SELECT fight FROM patrols WHERE player_id = ?', [$this->playerId]);
        self::assertIsString($stored);
        self::assertStringContainsString('"first_move":true', $stored);
        self::assertStringNotContainsString('cop_first', $stored, "The cop's line isn't stored, so the previous release can still read the fight.");
        self::assertSame(0, $this->dice->left());

        $reloaded = $this->patrols()->latest($this->playerId);
        self::assertTrue($reloaded?->fight?->firstMove, 'A reload never rolls again.');
        self::assertSame(0, $this->dice->left());

        // A hit for 13, and no answer from the rifleman.
        $this->dice->then(1, 125);
        $moved = $this->patrols()->move($this->playerId, 1, 0, Move::Attack, $this->now);

        self::assertSame(17, $moved->fight?->enemyHealth);
        self::assertSame(100, $this->state()->health);
        self::assertSame(0, $this->dice->left());

        $this->dice->then(1, 125, 90, 1, 125, self::NO_DROP);
        $won = $this->patrols()->move($this->playerId, 1, 1, Move::FightItOut, $this->now);
        self::assertSame(PatrolStatus::Won, $won->status);
        self::assertStringContainsString('"first_move":true', $this->log());
    }

    public function testACopWhoDoesNotMoveFirstFightsLikeAnyoneElse(): void
    {
        $this->playerId = $this->makePlayer('cop@example.com', name: 'Rook', background: Background::Cop)->id;
        $fight = $this->startFight(Risk::Patrol, 'motor-rifleman', firstMoveRoll: 16);

        self::assertFalse($fight->fight?->firstMove);
        self::assertCount(1, $fight->fight->shownLog(), 'Only the contact line.');

        // A miss, then the rifleman hits for 10.
        $this->dice->then(94, 1, 100);
        $this->patrols()->move($this->playerId, 1, 0, Move::Attack, $this->now);
        self::assertSame(90, $this->state()->health);
    }

    public function testACopMovesFirstInAFightFromAnEventToo(): void
    {
        $this->playerId = $this->makePlayer('cop@example.com', name: 'Rook', background: Background::Cop)->id;
        $this->startEvent(Risk::Patrol, 'checkpoint');

        // "Sometimes" comes up, a fight with the dog team, then the seed and the cop's roll.
        $this->dice->then(25, self::SEED, 1);
        $fight = $this->patrols()->choose($this->playerId, 1, 'go-around', $this->now);

        self::assertSame(PatrolStatus::Fight, $fight->status);
        self::assertSame('dog-team', $fight->fight?->enemyId);
        self::assertTrue($fight->fight->firstMove);
        self::assertSame(LogLine::CopFirst, $fight->fight->shownLog()[1]->line);
        self::assertTrue($this->patrols()->latest($this->playerId)?->fight?->firstMove, 'Kept with the fight.');
    }

    public function testOnlyACopRollsToMoveFirst(): void
    {
        $fight = $this->startFight(Risk::Patrol, 'motor-rifleman');
        self::assertFalse($fight->fight?->firstMove, 'The mechanic never moves first.');
        self::assertSame(0, $this->dice->left());

        $this->dice->then(1, 125, 90, 1, 125, 90, 1, 125, self::NO_DROP);
        $this->patrols()->move($this->playerId, 1, 0, Move::FightItOut, $this->now);
        $this->startEvent(Risk::Patrol, 'checkpoint', serial: 1);
        $this->dice->then(25, self::SEED);
        $ambush = $this->patrols()->choose($this->playerId, 2, 'go-around', $this->now);

        self::assertSame('dog-team', $ambush->fight?->enemyId);
        self::assertFalse($ambush->fight->firstMove);
        self::assertSame(0, $this->dice->left());
    }

    public function testALossTakesCarriedSuppliesAndLocksThePlayerOutUntil0400(): void
    {
        $this->states()->setHealth($this->playerId, 8, $this->now);
        $this->startFight(Risk::Patrol, 'motor-rifleman');

        // A miss, then the rifleman hits for 10.
        $this->dice->then(94, 1, 100);
        $lost = $this->patrols()->move($this->playerId, 1, 0, Move::Attack, $this->now);

        self::assertSame(PatrolStatus::Lost, $lost->status);
        self::assertSame([0, -50, -8], [$lost->changes->xp, $lost->changes->supplies, $lost->changes->health]);
        $state = $this->state();
        self::assertSame(0, $state->health);
        self::assertSame(0, $state->supplies, 'All carried supplies are gone.');
        self::assertTrue($state->outUntilReset);
        self::assertSame(14, $state->patrolsLeft);
        $this->assertRefused(Refusal::OutUntilReset, fn () => $this->patrols()->start($this->playerId, 1, Risk::Quiet, $this->now));

        $this->now = new \DateTimeImmutable('2026-12-04 09:00:00', new \DateTimeZone('UTC')); // 0400 EST
        $fresh = $this->state();
        self::assertFalse($fresh->outUntilReset);
        self::assertSame(100, $fresh->health);
        self::assertSame(15, $fresh->patrolsLeft);
        self::assertSame(0, $fresh->supplies);
    }

    public function testALossLeavesTheStashAlone(): void
    {
        $this->states()->setStashed($this->playerId, 30, $this->now);
        $this->states()->setHealth($this->playerId, 8, $this->now);
        $this->startFight(Risk::Patrol, 'motor-rifleman');

        $this->dice->then(94, 1, 100);
        $lost = $this->patrols()->move($this->playerId, 1, 0, Move::Attack, $this->now);

        self::assertSame(PatrolStatus::Lost, $lost->status);
        self::assertSame(-50, $lost->changes->supplies, 'Only what was carried.');
        self::assertSame(0, $this->state()->supplies);
        self::assertSame(30, $this->state()->stashed);

        $this->now = new \DateTimeImmutable('2026-12-04 09:00:00', new \DateTimeZone('UTC')); // 0400 EST
        self::assertSame(30, $this->state()->stashed);
    }

    public function testAFightStartsWithTheHealthThatCameBackOnItsOwnAndHealsNoMoreWhileOpen(): void
    {
        $this->states()->setHealth($this->playerId, 40, $this->now);
        $this->advance(60 * 60);

        $this->startFight(Risk::Patrol, 'motor-rifleman');
        self::assertSame(65, $this->state()->health);

        $this->advance(60 * 60);
        self::assertSame(65, $this->state()->health, 'None comes back while the fight is open.');

        // Hit 13, then the rifleman hits for 10.
        $this->dice->then(1, 125, 1, 100);
        $this->patrols()->move($this->playerId, 1, 0, Move::Attack, $this->now);
        self::assertSame(55, $this->state()->health);
    }

    public function testAnEventThatTurnsIntoAFightStartsItWithTheHealthThatCameBack(): void
    {
        $this->states()->setHealth($this->playerId, 40, $this->now);
        $this->startEvent(Risk::Patrol, 'halcon-bridge');
        $this->advance(60 * 60);
        $this->dice->then(self::SEED);

        $fight = $this->patrols()->choose($this->playerId, 1, 'take-him', $this->now);

        self::assertSame(PatrolStatus::Fight, $fight->status);
        self::assertSame(65, $this->state()->health, 'Stored when the fight starts.');
        $this->advance(60 * 60);
        self::assertSame(65, $this->state()->health);
    }

    public function testFallingBackPaysNothingAndThePatrolStillCounts(): void
    {
        $this->startFight(Risk::Patrol, 'motor-rifleman');

        // A failed try: the rifleman's sure hit, 10. Then away.
        $this->dice->then(61, 100);
        $caught = $this->patrols()->move($this->playerId, 1, 0, Move::FallBack, $this->now);
        self::assertSame(PatrolStatus::Fight, $caught->status);
        self::assertSame(LogLine::FallBackCaught, $caught->fight?->log[1]->line);

        $this->dice->then(60);
        $away = $this->patrols()->move($this->playerId, 1, 1, Move::FallBack, $this->now);

        self::assertSame(PatrolStatus::FellBack, $away->status);
        self::assertSame([0, 0, -10], [$away->changes->xp, $away->changes->supplies, $away->changes->health]);
        self::assertSame(0, $this->state()->xp);
        self::assertSame(14, $this->state()->patrolsLeft);
        self::assertNull($this->patrols()->blocked($this->state(), $away, $this->stories()->current($this->playerId)), 'The next patrol can start.');
    }

    public function testAnEventPaysSuppliesAtTheRisksPay(): void
    {
        $this->startEvent(Risk::Hunt, 'neighbor');

        $done = $this->patrols()->choose($this->playerId, 1, 'move-on', $this->now);

        self::assertSame(PatrolStatus::Done, $done->status);
        self::assertSame(24, $done->changes->supplies, 'Medium is 12, doubled on a Hunt.');
        self::assertSame(74, $this->state()->supplies);
    }

    public function testAnEventNeverDropsAPlayerBelowOneHealth(): void
    {
        $this->states()->setHealth($this->playerId, 5, $this->now);
        $this->startEvent(Risk::Patrol, 'trip-line');

        $done = $this->patrols()->choose($this->playerId, 1, 'move-on', $this->now);

        self::assertSame(-4, $done->changes->health);
        self::assertSame(1, $this->state()->health);
    }

    public function testLostSuppliesNeverGoBelowZero(): void
    {
        $this->carry(3);
        $this->startEvent(Risk::Patrol, 'fever');

        $done = $this->patrols()->choose($this->playerId, 1, 'give', $this->now);

        self::assertSame(-3, $done->changes->supplies);
        self::assertSame(0, $this->state()->supplies);
    }

    public function testAnEventThatTurnsIntoAFightStartsItAtThePatrolsRiskAndPaysAtIt(): void
    {
        $this->startEvent(Risk::Hunt, 'halcon-bridge');
        $this->dice->then(self::SEED);

        $fight = $this->patrols()->choose($this->playerId, 1, 'take-him', $this->now);

        self::assertSame(PatrolStatus::Fight, $fight->status);
        self::assertSame('halcon', $fight->fight?->enemyId);
        self::assertSame('take-him', $fight->choiceId);
        self::assertSame(14, $this->state()->patrolsLeft, 'Still one patrol.');

        // Hit 14, the halcón misses (it hits on 81 or less); hit 14, down.
        $this->dice->then(1, 125, 90, 1, 125, self::NO_DROP);
        $won = $this->patrols()->move($this->playerId, 1, 0, Move::FightItOut, $this->now);

        self::assertSame(PatrolStatus::Won, $won->status);
        self::assertSame([20, 60], [$won->changes->xp, $won->changes->supplies], 'A scout pays 10 XP and 30 supplies, doubled on a Hunt.');
    }

    public function testAChoiceCountsOnceAndMustBeOneOfTheEvents(): void
    {
        $this->startEvent(Risk::Patrol, 'neighbor');

        $this->assertRefused(Refusal::NotAChoice, fn () => $this->patrols()->choose($this->playerId, 1, 'take-it-all', $this->now));
        $this->patrols()->choose($this->playerId, 1, 'move-on', $this->now);
        $this->assertRefused(Refusal::ChoiceStale, fn () => $this->patrols()->choose($this->playerId, 1, 'move-on', $this->now));

        self::assertSame(62, $this->state()->supplies, 'Paid once.');
    }

    public function testAFightLeftOpenAcross0400StaysOpenAndKeepsItsHealth(): void
    {
        $this->startFight(Risk::Patrol, 'motor-rifleman');
        $this->dice->then(94, 1, 100);
        $this->patrols()->move($this->playerId, 1, 0, Move::Attack, $this->now);
        self::assertSame(90, $this->state()->health);

        $this->now = new \DateTimeImmutable('2026-12-04 09:00:00', new \DateTimeZone('UTC')); // 0400 EST
        $state = $this->state();

        self::assertSame('2026-12-04', $state->gameDay);
        self::assertSame(15, $state->patrolsLeft, 'A new day of patrols.');
        self::assertSame(90, $state->health, 'Waiting for the reset never heals a fight.');
        $latest = $this->patrols()->latest($this->playerId);
        self::assertSame(PatrolStatus::Fight, $latest?->status);
        self::assertSame(1, $latest->fight?->round);
        self::assertSame(Refusal::FightOpen, $this->patrols()->blocked($state, $latest, $this->stories()->current($this->playerId)));

        // It ends where it left off: a loss still locks until the next 0400.
        $this->states()->setHealth($this->playerId, 8, $this->now);
        $this->dice->then(94, 1, 100);
        $lost = $this->patrols()->move($this->playerId, 1, 1, Move::Attack, $this->now);

        self::assertSame(PatrolStatus::Lost, $lost->status);
        self::assertTrue($this->state()->outUntilReset);
        self::assertSame(15, $this->state()->patrolsLeft, "The fight was yesterday's patrol.");
    }

    /**
     * Start a fight with this enemy: no event, then its role, its side, and the seed. For a cop,
     * $firstMoveRoll is the roll to move first.
     */
    private function startFight(Risk $risk, string $enemyId, int $serial = 0, ?Balance $balance = null, ?int $firstMoveRoll = null): Patrol
    {
        $enemy = Catalog::load(self::ROOT . '/config')->enemy($enemyId);
        $roles = $this->rules()->roleWeights($risk);
        $before = 0;
        foreach ($roles as $role => $weight) {
            if ($role === $enemy->role->value) {
                break;
            }
            $before += $weight;
        }

        // The side's roll: the first number in its share of the weights.
        $side = 1;
        foreach ($this->rules()->factionWeights() as $faction => $weight) {
            if ($faction === $enemy->faction->value) {
                break;
            }
            $side += $weight;
        }

        $this->dice->then(100, $before + 1, $side, 0, self::SEED);
        if ($firstMoveRoll !== null) {
            $this->dice->then($firstMoveRoll);
        }
        $patrol = $this->patrols($balance)->start($this->playerId, $serial, $risk, $this->now);
        self::assertSame($enemyId, $patrol->fight?->enemyId);

        return $patrol;
    }

    /**
     * Start this event: the event roll, then its place in config/events.php.
     */
    private function startEvent(Risk $risk, string $eventId, int $serial = 0): Patrol
    {
        $index = array_search($eventId, array_keys(Catalog::load(self::ROOT . '/config')->events()), true);
        self::assertIsInt($index);

        $this->dice->then(1, $index);
        $patrol = $this->patrols()->start($this->playerId, $serial, $risk, $this->now);
        self::assertSame($eventId, $patrol->eventId);

        return $patrol;
    }

    /**
     * @param \Closure(): mixed $action
     */
    private function assertRefused(Refusal $refusal, \Closure $action): void
    {
        try {
            $action();
            self::fail('Expected the refusal ' . $refusal->name);
        } catch (PatrolRefused $exception) {
            self::assertSame($refusal, $exception->refusal);
        }
    }

    private function patrols(?Balance $balance = null): Patrols
    {
        $balance ??= $this->balance();

        return new Patrols(
            $this->db,
            $this->states($balance),
            Catalog::load(self::ROOT . '/config'),
            PatrolRules::fromBalance($balance),
            new Combat(CombatRules::fromBalance($balance), $this->dice),
            $this->dice,
            $this->logger,
            $this->stories($balance),
            $this->boards($this->states($balance), $balance),
            eventPosts: $this->eventPosts,
        );
    }

    /**
     * Turn event posts on for this test, with dice of their own, so the fights' scripts stay as they
     * are. Returns those dice: script one roll for each post.
     */
    private function postEvents(): ScriptedDice
    {
        $picks = new ScriptedDice();
        $this->eventPosts = new EventPosts($this->db, new Posts($this->db), Catalog::load(self::ROOT . '/config')->net(), $picks, $this->logger);

        return $picks;
    }

    private function rules(): PatrolRules
    {
        return PatrolRules::fromBalance($this->balance());
    }

    private function states(?Balance $balance = null): PlayerStates
    {
        return new PlayerStates($this->db, $this->clock, $balance ?? $this->balance(), Catalog::load(self::ROOT . '/config'));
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
     * The real balance file, with level 2 at 10 XP and level 3 at 20, so one win crosses both.
     */
    private function closeMarks(): Balance
    {
        $real = $this->balance();
        $settings = [];
        foreach (['clock', 'patrol', 'player', 'levels', 'gear', 'backgrounds', 'combat', 'enemies', 'enemy_growth', 'economy', 'events', 'healing', 'story', 'bosses', 'runs', 'signatures', 'holdouts', 'bounties', 'second_wind'] as $section) {
            $settings[$section] = $real->array($section);
        }
        $settings['levels']['xp'] = array_replace($real->array('levels.xp'), [2 => 10, 3 => 20]);

        return new Balance($settings);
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
