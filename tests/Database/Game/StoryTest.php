<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Game;

use FreeCountry\Balance\Balance;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\FightStatus;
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
use FreeCountry\Game\Story\Briefings;
use FreeCountry\Game\Story\GuidedFight;
use FreeCountry\Game\Story\InvasionNight;
use FreeCountry\Game\Story\PlayerStory;
use FreeCountry\Game\Story\StoryRefusal;
use FreeCountry\Game\Story\StoryRefused;
use FreeCountry\Tests\Support\AccountTestCase;
use FreeCountry\Tests\Support\ScriptedDice;
use FreeCountry\Tests\Support\StoryStart;

/**
 * The story path on the server (decisions 47, 54 and 55): invasion night, Harlan's briefings and the
 * story events on patrol, with the locks and serials every action carries. The dice are scripted,
 * with the numbers in config/balance.php and the sample content's six invasion night cards.
 *
 * A patrol's rolls with a set open: the event roll (1 is an event on any risk), then the story's
 * share (75), then which of the open set's events it is. While a step waits for the set, only which
 * of its events it is (decision 59).
 */
final class StoryTest extends AccountTestCase
{
    private const SEED = 4242;

    /** A win's last roll is for a drop: one in gear.drop_one_in drops. Anything but 1 drops nothing. */
    private const NO_DROP = 2;

    private ScriptedDice $dice;

    private int $playerId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dice = new ScriptedDice();
    }

    // Invasion night -----------------------------------------------------------------------------

    public function testInvasionNightPlaysOnceThroughItsCardsAndTheGuidedFight(): void
    {
        $this->player(StoryStart::None);
        $night = $this->night();
        self::assertSame(7, $night->steps(), 'Six cards and the fight.');
        self::assertSame(3, $night->fightStep());

        $story = $this->stories()->current($this->playerId);
        self::assertFalse($story->nightDone);
        foreach ([0, 1, 2] as $step) {
            self::assertSame($step, $night->card($step));
            $story = $night->next($this->playerId, $story->serial, $step, $this->now);
        }

        // The guided fight, against the recon scout at the player's level.
        self::assertSame(3, $story->nightStep);
        self::assertNull($night->card(3));
        $fight = $story->nightFight;
        self::assertNotNull($fight);
        self::assertSame('recon-scout', $fight->enemyId);
        self::assertSame(100, InvasionNight::maxHealth($fight));
        foreach ([Move::Attack, Move::TakeCover, Move::Bandage, Move::Aim, Move::Attack] as $round => $move) {
            self::assertSame($move, $night->guidedFight()->asks($fight));
            $story = $night->move($this->playerId, $story->serial, $round, $move, $this->now);
            $fight = $story->nightFight;
            self::assertNotNull($fight);
        }
        self::assertSame(FightStatus::Won, $fight->status);

        foreach ([3, 4, 5] as $step) {
            self::assertFalse($night->isLast($step));
            $story = $night->next($this->playerId, $story->serial, $step, $this->now);
        }
        self::assertTrue($night->isLast(6));
        self::assertSame(5, $night->card(6), 'The sixth card.');
        $story = $night->next($this->playerId, $story->serial, 6, $this->now);

        self::assertTrue($story->nightDone);
        self::assertSame(1, $this->stories()->rules()->openSet($story), 'Report in opens set 1.');
        $this->assertStoryRefused(StoryRefusal::NightDone, fn () => $night->next($this->playerId, $story->serial, 6, $this->now));
        $this->assertStoryRefused(StoryRefusal::NightDone, fn () => $night->move($this->playerId, $story->serial, 5, Move::Attack, $this->now));
        self::assertStringContainsString('Invasion night done', $this->log());
    }

    public function testInvasionNightPaysNothingAndLeavesThePlayersDayAsItWas(): void
    {
        $this->player(StoryStart::None);
        $before = $this->state();
        $gear = $this->rows('player_gear');

        $this->playNight();

        $after = $this->state();
        self::assertSame(
            [$before->xp, $before->level, $before->supplies, $before->stashed, $before->patrolsLeft, $before->health, $before->maxHealth],
            [$after->xp, $after->level, $after->supplies, $after->stashed, $after->patrolsLeft, $after->health, $after->maxHealth],
            'No XP, no supplies, no patrol used, and full health.',
        );
        self::assertSame(100, $after->health);
        self::assertNull($this->patrols()->latest($this->playerId), 'No patrol, so no fight won and no drop.');
        self::assertSame($gear, $this->rows('player_gear'), 'No gear.');
        self::assertSame([], $this->dice->asked, 'Nothing is rolled.');
    }

    public function testOnlyTheMoveTheFightAsksForPlaysAndAResentFormChangesNothing(): void
    {
        $this->player(StoryStart::None);
        $night = $this->night();
        $story = $this->stories()->current($this->playerId);

        // A double tap on the first card: the second Next carries the old serial.
        $night->next($this->playerId, $story->serial, 0, $this->now);
        $this->assertStoryRefused(StoryRefusal::NightStale, fn () => $night->next($this->playerId, $story->serial, 0, $this->now));
        self::assertSame(1, $this->stories()->current($this->playerId)->nightStep);

        $story = $this->stories()->current($this->playerId);
        $story = $night->next($this->playerId, $story->serial, 1, $this->now);
        $story = $night->next($this->playerId, $story->serial, 2, $this->now);
        $this->assertStoryRefused(StoryRefusal::FightNotOver, fn () => $night->next($this->playerId, $story->serial, 3, $this->now));

        foreach ([Move::Aim, Move::TakeCover, Move::Bandage, Move::FallBack, Move::FightItOut] as $move) {
            $this->assertStoryRefused(StoryRefusal::NotThatMove, fn () => $night->move($this->playerId, $story->serial, 0, $move, $this->now));
        }
        $played = $night->move($this->playerId, $story->serial, 0, Move::Attack, $this->now);
        $this->assertStoryRefused(StoryRefusal::NightStale, fn () => $night->move($this->playerId, $story->serial, 0, Move::Attack, $this->now));
        $this->assertStoryRefused(StoryRefusal::NightStale, fn () => $night->move($this->playerId, $played->serial, 0, Move::TakeCover, $this->now));

        $now = $this->stories()->current($this->playerId);
        self::assertSame(1, $now->nightFight?->round, 'One move played.');
        self::assertEquals($now, $this->stories()->current($this->playerId), 'A reload shows the same fight.');
    }

    public function testNoPatrolBeforeInvasionNight(): void
    {
        $this->player(StoryStart::None);

        $this->assertPatrolRefused(Refusal::NightFirst, fn () => $this->patrols()->start($this->playerId, 0, Risk::Quiet, $this->now));
        self::assertSame(15, $this->state()->patrolsLeft);
        self::assertSame([], $this->dice->asked);
    }

    // Briefings -----------------------------------------------------------------------------------

    public function testABriefingComesAtItsLevelOnceItsSetIsFound(): void
    {
        $this->player(StoryStart::Night);
        $rules = $this->stories()->rules();

        $this->states()->setLevel($this->playerId, 2, $this->now);
        self::assertNull($rules->dueBriefing($this->story(), 2), 'Set 1 first.');
        self::assertNull($this->blocked(), 'The player can patrol to find it.');

        $this->stories()->setStep($this->playerId, 0, 1, $this->now);
        self::assertSame(1, $rules->dueBriefing($this->story(), 2));
        self::assertSame(Refusal::BriefingWaiting, $this->blocked());
        $this->assertPatrolRefused(Refusal::BriefingWaiting, fn () => $this->patrols()->start($this->playerId, 0, Risk::Patrol, $this->now));
        self::assertSame(15, $this->state()->patrolsLeft, 'A patrol waits for the briefing.');
    }

    public function testOpeningABriefingPaysItsDropOnceIntoCarriedSupplies(): void
    {
        $this->player(StoryStart::Night);
        $this->states()->setLevel($this->playerId, 2, $this->now);
        $this->states()->setStashed($this->playerId, 30, $this->now);
        $story = $this->stories()->setStep($this->playerId, 0, 1, $this->now);

        $opened = $this->briefings()->open($this->playerId, $story->serial, 1, $this->now);

        self::assertSame(25, $opened['drop']);
        self::assertSame(1, $opened['story']->briefingsHad);
        self::assertSame([75, 30], [$this->state()->supplies, $this->state()->stashed], 'Into what the player carries.');
        self::assertSame(1, $this->stories()->rules()->currentOrder($this->story()), 'Its order is the current order.');
        self::assertNull($this->blocked(), 'The patrol can go.');

        // The same form again, and a form for a briefing that isn't due.
        $this->assertStoryRefused(StoryRefusal::BriefingStale, fn () => $this->briefings()->open($this->playerId, $story->serial, 1, $this->now));
        $this->assertStoryRefused(StoryRefusal::BriefingStale, fn () => $this->briefings()->open($this->playerId, $opened['story']->serial, 1, $this->now));
        $this->assertStoryRefused(StoryRefusal::BriefingStale, fn () => $this->briefings()->open($this->playerId, $opened['story']->serial, 2, $this->now));
        self::assertSame(75, $this->state()->supplies, 'Paid once.');
        self::assertStringContainsString('Briefing opened', $this->log());
    }

    public function testBriefingsComeOneAtATimeInOrderEachAfterItsSet(): void
    {
        $this->player(StoryStart::Night);
        $this->states()->setLevel($this->playerId, 9, $this->now);
        $rules = $this->stories()->rules();

        $story = $this->stories()->setStep($this->playerId, 0, 1, $this->now);
        self::assertSame(1, $rules->dueBriefing($story, 9), 'Level 9, but the first briefing first.');
        $this->assertStoryRefused(StoryRefusal::BriefingStale, fn () => $this->briefings()->open($this->playerId, $story->serial, 2, $this->now));

        $story = $this->briefings()->open($this->playerId, $story->serial, 1, $this->now)['story'];
        self::assertNull($rules->dueBriefing($story, 9), 'Briefing 2 waits for set 2.');
        self::assertSame(2, $rules->openSet($story));
        self::assertTrue($rules->chance($story, 9)->certain(), 'And every patrol is a story event until it is found.');

        $story = $this->stories()->setStep($this->playerId, 1, 2, $this->now);
        $story = $this->briefings()->open($this->playerId, $story->serial, 2, $this->now)['story'];
        self::assertSame(2, $story->briefingsHad);
        self::assertSame(50 + 25 + 50, $this->state()->supplies);
    }

    public function testTheLastBriefingOpensBakalar(): void
    {
        $this->player(StoryStart::Night);
        $this->states()->setLevel($this->playerId, 8, $this->now);
        $story = $this->stories()->setStep($this->playerId, 3, 4, $this->now);
        self::assertFalse($this->stories()->rules()->bakalarOpen($story));

        $story = $this->briefings()->open($this->playerId, $story->serial, 4, $this->now)['story'];

        self::assertTrue($this->stories()->rules()->bakalarOpen($story));
        self::assertSame(150, $this->state()->supplies, 'A drop of 100.');
        self::assertNull($this->stories()->rules()->openSet($story), 'Set 5 waits for the Bakalar win.');
    }

    public function testABriefingWaitsWhileAFightIsOpen(): void
    {
        // The fight starts at level 1. At level 2 the patrol would be a story event (decision 59).
        $this->player(StoryStart::Night);
        $this->startFight();
        $this->states()->setLevel($this->playerId, 2, $this->now);
        $story = $this->stories()->setStep($this->playerId, 0, 1, $this->now);

        $this->assertStoryRefused(StoryRefusal::FightOpen, fn () => $this->briefings()->open($this->playerId, $story->serial, 1, $this->now));
        self::assertSame(0, $this->story()->briefingsHad);
    }

    public function testTheDropNeverPassesTheMostAPlayerCanCarry(): void
    {
        $this->player(StoryStart::Night);
        $this->states()->setLevel($this->playerId, 2, $this->now);
        $this->states()->addSupplies($this->playerId, PlayerStates::MAX_SUPPLIES - 60, $this->now);
        $story = $this->stories()->setStep($this->playerId, 0, 1, $this->now);

        self::assertSame(10, $this->briefings()->open($this->playerId, $story->serial, 1, $this->now)['drop']);
        self::assertSame(PlayerStates::MAX_SUPPLIES, $this->state()->supplies);
    }

    // Story events on patrol -----------------------------------------------------------------------

    public function testAStoryEventTakesThePlaceOfANormalEventAndIsFoundOnce(): void
    {
        $this->player(StoryStart::Night);

        $patrol = $this->startStoryEvent(0, 'story-1');
        self::assertTrue($patrol->story);
        self::assertSame(PatrolStatus::Event, $patrol->status);
        self::assertSame(14, $this->state()->patrolsLeft, 'It uses the patrol like any event.');
        self::assertSame([], $this->story()->found, 'Found when its choice is made.');

        $done = $this->patrols()->choose($this->playerId, 1, 'first', $this->now);
        self::assertSame(PatrolStatus::Done, $done->status);
        self::assertTrue($done->story);
        self::assertSame(['story-1'], $this->story()->found);
        $this->assertPatrolRefused(Refusal::ChoiceStale, fn () => $this->patrols()->choose($this->playerId, 1, 'first', $this->now));
        self::assertSame(['story-1'], $this->story()->found, 'Once.');

        // The next one comes from what is left of the set.
        $next = $this->startStoryEvent(1, 'story-3', serial: 1);
        self::assertSame([[1, 100], [1, 100], [0, 1]], array_slice($this->dice->asked, -3), 'Two events left to pick from.');
        self::assertTrue($next->story);
    }

    public function testPastTheShareThePatrolRunsIntoANormalEvent(): void
    {
        $this->player(StoryStart::Night);
        $this->dice->then(1, 76, 0);

        $patrol = $this->patrols()->start($this->playerId, 0, Risk::Patrol, $this->now);

        self::assertFalse($patrol->story);
        self::assertSame(array_key_first(Catalog::load(self::ROOT . '/config')->events()), $patrol->eventId);
    }

    public function testAStoryEventsChoicesWorkLikeAnyEventsAtThePatrolsRisk(): void
    {
        $this->player(StoryStart::Night);

        // story-2's first choice finds supplies, small: 5, doubled on a Hunt.
        $this->startStoryEvent(1, 'story-2', Risk::Hunt);
        $done = $this->patrols()->choose($this->playerId, 1, 'first', $this->now);
        self::assertSame(10, $done->changes->supplies);
        self::assertSame(60, $this->state()->supplies);

        // story-3's first choice is a fight with the halcón, at the patrol's risk.
        $this->startStoryEvent(1, 'story-3', Risk::Hunt, serial: 1);
        $this->dice->then(self::SEED);
        $fight = $this->patrols()->choose($this->playerId, 2, 'first', $this->now);
        self::assertSame(PatrolStatus::Fight, $fight->status);
        self::assertSame('halcon', $fight->fight?->enemyId);
        self::assertTrue($fight->story);
        self::assertSame(['story-2', 'story-3'], $this->story()->found, 'Found when the choice is made, however it ends.');

        $this->dice->then(1, 125, 90, 1, 125, self::NO_DROP);
        $won = $this->patrols()->move($this->playerId, 2, 0, Move::FightItOut, $this->now);
        self::assertSame(PatrolStatus::Won, $won->status);
        self::assertTrue($won->story, 'The result still knows it was a story event, for its intel line.');
        self::assertSame('story-3', $won->eventId);
        self::assertSame([20, 60], [$won->changes->xp, $won->changes->supplies], 'Paid at the Hunt.');
    }

    public function testAStoryEventsSometimesResultComesAtTheEventsShare(): void
    {
        $this->player(StoryStart::Night);
        $this->startStoryEvent(0, 'story-1');
        $this->dice->then(1, self::SEED);

        $fight = $this->patrols()->choose($this->playerId, 1, 'second', $this->now);

        self::assertTrue($fight->sometimes);
        self::assertSame('recon-scout', $fight->fight?->enemyId);
        self::assertSame([1, 100], $this->dice->asked[3], 'The sometimes roll, at events.sometimes_percent.');
    }

    public function testStoryEventsNeverDropAPlayerBelowOneHealthOrSuppliesBelowZero(): void
    {
        $this->player(StoryStart::Night);
        $this->stories()->setStep($this->playerId, 3, 3, $this->now);
        $this->states()->setHealth($this->playerId, 2, $this->now);

        // story-11 is in set 4: its second choice loses supplies, small.
        $this->carry(3);
        $this->startStoryEvent(1, 'story-11');
        self::assertSame(-3, $this->patrols()->choose($this->playerId, 1, 'second', $this->now)->changes->supplies);
        self::assertSame(0, $this->state()->supplies);

        // Back to set 3 for story-9: its first choice sometimes loses health, small.
        $this->stories()->setStep($this->playerId, 2, 2, $this->now);
        $this->startStoryEvent(2, 'story-9', serial: 1);
        $this->dice->then(1);
        $done = $this->patrols()->choose($this->playerId, 2, 'first', $this->now);
        self::assertSame(-1, $done->changes->health);
        self::assertSame(1, $this->state()->health);
    }

    public function testTheLastSetWaitsForTheBakalarFlag(): void
    {
        $this->player(StoryStart::Night);
        $this->stories()->setStep($this->playerId, 4, 4, $this->now);

        // No set open: the event roll comes straight to a normal event, with no share roll.
        $this->dice->then(1, 0);
        self::assertFalse($this->patrols()->start($this->playerId, 0, Risk::Patrol, $this->now)->story);
        $this->patrols()->choose($this->playerId, 1, 'move-on', $this->now);

        $this->stories()->setBeaten($this->playerId, true, false, $this->now);
        self::assertTrue($this->startStoryEvent(2, 'story-15', serial: 1)->story);
    }

    public function testTheDevToolsMakeTheNextPatrolAStoryEventOnce(): void
    {
        $this->player(StoryStart::Night);
        $this->stories()->setNext($this->playerId, true, $this->now);

        $this->dice->then(1);
        $patrol = $this->patrols()->start($this->playerId, 0, Risk::Hunt, $this->now);
        self::assertSame('story-2', $patrol->eventId);
        self::assertSame([[0, 2]], $this->dice->asked, 'No event roll and no share roll.');
        self::assertFalse($this->story()->next, 'Once.');
    }

    public function testWhileABriefingWaitsEveryPatrolIsAStoryEventUntilTheSetIsFound(): void
    {
        // Level 2 with set 1 unfound: briefing 1 waits for it (decision 59).
        $this->player(StoryStart::Night);
        $this->states()->setLevel($this->playerId, 2, $this->now);

        // Each patrol, on any risk, is the first story event left: no event roll and no share roll.
        // Each choice ends the patrol as an event, and story-3's "usually" takes a roll of 100.
        $this->dice->then(0, 0, 0, 100);
        foreach ([[Risk::Quiet, 'story-1', 'first'], [Risk::Patrol, 'story-2', 'second'], [Risk::Hunt, 'story-3', 'second']] as $serial => [$risk, $eventId, $choice]) {
            $patrol = $this->patrols()->start($this->playerId, $serial, $risk, $this->now);
            self::assertTrue($patrol->story);
            self::assertSame($eventId, $patrol->eventId);
            self::assertSame(PatrolStatus::Done, $this->patrols()->choose($this->playerId, $serial + 1, $choice, $this->now)->status);
        }

        self::assertSame([[0, 2], [0, 1], [0, 0], [1, 100]], $this->dice->asked, 'Only which open event, and the last choice.');
        self::assertSame(['story-1', 'story-2', 'story-3'], $this->story()->found);
        self::assertSame(12, $this->state()->patrolsLeft, 'Three patrols.');
        self::assertSame(1, $this->stories()->rules()->dueBriefing($this->story(), 2), 'The set is found, and the briefing is due.');
        $this->assertPatrolRefused(Refusal::BriefingWaiting, fn () => $this->patrols()->start($this->playerId, 3, Risk::Patrol, $this->now));
    }

    public function testAStoryPatrolIsStoredSoTheReleaseBeforeCanStillReadIt(): void
    {
        $this->player(StoryStart::Night);
        $this->startStoryEvent(0, 'story-1');

        $row = $this->db->fetchOne('SELECT status, event_id, choice_id, story_event, story_serial, serial FROM patrols WHERE player_id = ?', [$this->playerId]);
        self::assertSame(['status' => 'done', 'event_id' => null, 'choice_id' => null, 'story_event' => 'story-1', 'story_serial' => 1, 'serial' => 1], $row);
        $open = $this->patrols()->latest($this->playerId);
        self::assertSame(PatrolStatus::Event, $open?->status, 'It reads back as open.');

        // The release before starts the next patrol with its own columns only.
        $this->db->execute("UPDATE patrols SET serial = 2, status = 'event', event_id = 'neighbor' WHERE player_id = ?", [$this->playerId]);
        $latest = $this->patrols()->latest($this->playerId);
        self::assertNotNull($latest);
        self::assertFalse($latest->story, 'The old story columns count only under their own serial.');
        self::assertSame('neighbor', $latest->eventId);
    }

    // Helpers --------------------------------------------------------------------------------------

    private function player(StoryStart $story): void
    {
        $this->playerId = $this->makePlayer(story: $story)->id;
    }

    /**
     * Play the whole night, every step as it asks.
     */
    private function playNight(): PlayerStory
    {
        $night = $this->night();
        $story = $this->stories()->current($this->playerId);
        while (!$story->nightDone) {
            $fight = $story->nightFight;
            $move = $fight === null ? null : $night->guidedFight()->asks($fight);
            $story = $fight !== null && $move !== null
                ? $night->move($this->playerId, $story->serial, $fight->round, $move, $this->now)
                : $night->next($this->playerId, $story->serial, $story->nightStep, $this->now);
        }

        return $story;
    }

    /**
     * Start a patrol that runs into the open set's event at $index, by the event roll and the share.
     */
    private function startStoryEvent(int $index, string $eventId, Risk $risk = Risk::Patrol, int $serial = 0): Patrol
    {
        $this->dice->then(1, 1, $index);
        $patrol = $this->patrols()->start($this->playerId, $serial, $risk, $this->now);
        self::assertSame($eventId, $patrol->eventId);

        return $patrol;
    }

    /**
     * Start a fight with the motor rifleman on a Patrol: no event, a rifleman, Russia, the seed.
     */
    private function startFight(): void
    {
        $this->dice->then(100, 23, 1, 0, self::SEED);
        self::assertSame('motor-rifleman', $this->patrols()->start($this->playerId, 0, Risk::Patrol, $this->now)->fight?->enemyId);
    }

    private function blocked(): ?Refusal
    {
        return $this->patrols()->blocked($this->state(), $this->patrols()->latest($this->playerId), $this->story());
    }

    /**
     * @param \Closure(): mixed $action
     */
    private function assertStoryRefused(StoryRefusal $refusal, \Closure $action): void
    {
        try {
            $action();
            self::fail('Expected the refusal ' . $refusal->name);
        } catch (StoryRefused $exception) {
            self::assertSame($refusal, $exception->refusal);
        }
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

    private function night(): InvasionNight
    {
        $balance = $this->balance();
        $catalog = Catalog::load(self::ROOT . '/config');
        $plan = $catalog->story()->night;
        self::assertNotNull($plan);

        return new InvasionNight(
            $this->db,
            $this->stories(),
            $this->states(),
            $catalog,
            GuidedFight::from($plan, $this->stories()->rules(), CombatRules::fromBalance($balance)),
            count((new ContentLoader(self::ROOT . '/content-sample'))->cards($plan->cards)['cards']),
            $this->logger,
        );
    }

    private function briefings(): Briefings
    {
        return new Briefings($this->db, $this->states(), $this->patrols(), $this->stories(), $this->logger);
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
            $this->boards($this->states(), $balance),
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

    private function story(): PlayerStory
    {
        return $this->stories()->current($this->playerId);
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
