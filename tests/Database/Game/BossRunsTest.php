<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Game;

use FreeCountry\Account\Background;
use FreeCountry\Balance\Balance;
use FreeCountry\Game\Board\SecondWinds;
use FreeCountry\Game\Board\WindNews;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\FightStatus;
use FreeCountry\Game\Combat\LogEntry;
use FreeCountry\Game\Combat\LogLine;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Combat\SignatureMove;
use FreeCountry\Game\Gear\GearItem;
use FreeCountry\Game\Gear\GearRefusal;
use FreeCountry\Game\Gear\GearRefused;
use FreeCountry\Game\Gear\OwnedItem;
use FreeCountry\Game\Gear\PlayerGear;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\Patrol\DropStatus;
use FreeCountry\Game\Patrol\PatrolRefused;
use FreeCountry\Game\Patrol\PatrolRules;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\Patrol\PatrolStatus;
use FreeCountry\Game\Patrol\Refusal;
use FreeCountry\Game\Patrol\Risk;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Game\Role;
use FreeCountry\Game\Shop\Shop;
use FreeCountry\Game\Shop\ShopRefusal;
use FreeCountry\Game\Shop\ShopRefused;
use FreeCountry\Game\Shop\ShopRules;
use FreeCountry\Game\Story\BossRules;
use FreeCountry\Game\Story\BossRun;
use FreeCountry\Game\Story\BossRuns;
use FreeCountry\Game\Story\Briefings;
use FreeCountry\Game\Story\PlayerRun;
use FreeCountry\Game\Story\PlayerStory;
use FreeCountry\Game\Story\RunRefusal;
use FreeCountry\Game\Story\RunRefused;
use FreeCountry\Game\Story\RunStatus;
use FreeCountry\Game\Story\StoryRefusal;
use FreeCountry\Game\Story\StoryRefused;
use FreeCountry\Game\Town\AidStation;
use FreeCountry\Game\Town\Stash;
use FreeCountry\Game\Town\TownRefusal;
use FreeCountry\Game\Town\TownRefused;
use FreeCountry\Net\EventPosts;
use FreeCountry\Net\Posts;
use FreeCountry\Tests\Support\AccountTestCase;
use FreeCountry\Tests\Support\ScriptedDice;
use FreeCountry\Tests\Support\StoryStart;

/**
 * The boss runs on the server (decisions 48 to 50 and 62 to 64): when each opens, its cards and
 * fights in order, health and Bandages across them, the loss, the win and what it pays once, the
 * boss gear and a full pack, the board, the locks and serials every action carries, the holdouts
 * after City Hall and the dev tools. The dice are scripted, with the numbers in config/balance.php
 * and the runs in config/story.php: four cards, the first guard after card 2, and the second guard
 * and the boss after card 4.
 *
 * A fight's start rolls its seed, and a cop's whether they move first. A won fight here has every
 * shot a hit at the top swing (1, then 125) and every answer a miss (100): a guard's is one Fight it
 * out, and the boss's one Attack a round, since Fight it out is off against a boss (decision 67).
 * The warned-strike boss rolls for its warning first (100 is no warning). The extra-guard boss calls
 * its guard under the line with no roll, in place of its attack.
 */
final class BossRunsTest extends AccountTestCase
{
    private const SEED = 4242;

    /** A board whose jobs no run finishes, so a run's supplies are its own. */
    private const QUIET_BOARD = ['stash', 'events', 'scouts'];

    private ScriptedDice $dice;

    private int $playerId;

    /** Event posts on the net, for the tests of them: null leaves them out. */
    private ?EventPosts $eventPosts = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dice = new ScriptedDice();
    }

    // When a run opens ----------------------------------------------------------------------------

    public function testBakalarOpensWithTheLevelEightBriefing(): void
    {
        $this->playerId = $this->makePlayer(story: StoryStart::Night)->id;
        $this->states()->setLevel($this->playerId, 8, $this->now);
        $this->stories()->setStep($this->playerId, 3, 4, $this->now);
        self::assertNull($this->runs()->rules()->townRun($this->story()), 'No boss button yet.');
        $this->assertRunRefused(RunRefusal::NotOpen, fn () => $this->start());

        $briefings = new Briefings($this->db, $this->states(), $this->patrols(), $this->stories(), $this->logger);
        $briefings->open($this->playerId, $this->story()->serial, 4, $this->now);

        self::assertSame('bakalar', $this->runs()->rules()->townRun($this->story())?->id);
        $run = $this->start();
        self::assertSame(['bakalar', RunStatus::Open, 0], [$run->runId, $run->status, $run->step]);
        $this->assertRunRefused(RunRefusal::NotOpen, fn () => $this->runs()->start($this->playerId, $run->serial, 'nowhere', $this->now));
    }

    public function testCityHallWaitsForItsLevelBakalarAndTheLastSet(): void
    {
        $this->atBakalar(9);
        $this->assertRunRefused(RunRefusal::NotOpen, fn () => $this->start('city-hall'), 'Bakalar first.');

        $this->stories()->setBeaten($this->playerId, true, false, $this->now);
        self::assertSame('city-hall', $this->runs()->rules()->townRun($this->story())?->id, 'One boss button at a time.');
        $this->assertRunRefused(RunRefusal::Beaten, fn () => $this->start('bakalar'));
        $this->assertRunRefused(RunRefusal::NotOpen, fn () => $this->start('city-hall'), 'Level 9, and set 5 not found.');

        $this->stories()->setStep($this->playerId, 4, 5, $this->now);
        $this->assertRunRefused(RunRefusal::NotOpen, fn () => $this->start('city-hall'), 'Level 9.');

        $this->states()->setLevel($this->playerId, 10, $this->now);
        self::assertSame('city-hall', $this->start('city-hall')->runId);
    }

    // A run ---------------------------------------------------------------------------------------

    public function testARunUsesOnePatrolAndPlaysItsCardsThenItsFightsInOrder(): void
    {
        $this->atBakalar();
        $this->quietBoard();
        $boss = $this->bossRun('bakalar');
        self::assertSame(7, $boss->steps(), 'Four cards and three fights.');
        $before = $this->state();

        $run = $this->start();
        $state = $this->state();
        self::assertSame($before->patrolsLeft - 1, $state->patrolsLeft, 'The run uses one patrol.');
        self::assertTrue($state->runOpen);
        self::assertSame([RunStatus::Open, 0, null, 1], [$run->status, $run->step, $run->fight, $run->serial]);
        self::assertSame(1, $boss->cardAt($run->step));

        $run = $this->next($run);
        self::assertSame([1, null], [$run->step, $run->fight]);
        self::assertSame(2, $boss->cardAt($run->step));

        // The first guard, grown to the player's level as on patrol, at the run's guard share of its
        // health and Attack (decision 66), with Fall back off.
        $this->dice->then(self::SEED);
        $run = $this->next($run);
        $fight = $run->fight;
        self::assertNotNull($fight);
        self::assertSame([2, 'dog-team', self::SEED], [$run->step, $fight->enemyId, $fight->seed]);
        $share = $this->bossRules()->guardPercent($boss);
        self::assertLessThan(100, $share, 'The balance file eases the guards.');
        $guard = $this->combatRules()->enemy(Role::Specialist, 8)->share($share);
        self::assertSame([$guard->health, $guard->attack, $guard->defense], [$fight->enemy->health, $fight->enemy->attack, $fight->enemy->defense]);
        self::assertTrue($fight->noFallBack);
        self::assertNull($fight->boss);
        $this->assertRunRefused(RunRefusal::RunStale, fn () => $this->next($run), 'No Next while the fight is open.');

        $run = $this->winFight($run);
        self::assertTrue($run->isOpen(), 'A guard\'s win is not the run\'s.');
        self::assertSame([0, 0], [$run->changes->xp, $run->changes->supplies]);
        self::assertSame([$before->xp, $before->supplies], [$this->state()->xp, $this->state()->supplies], 'Guards pay nothing.');

        $run = $this->next($run);
        self::assertSame([3, null], [$run->step, $run->fight]);
        self::assertSame(3, $boss->cardAt($run->step));
        $run = $this->next($run);
        self::assertSame(4, $boss->cardAt($run->step));

        $this->dice->then(self::SEED);
        $run = $this->next($run);
        self::assertSame([5, 'vdv-paratrooper'], [$run->step, $run->fight?->enemyId]);
        $run = $this->winFight($run);

        // The boss, right after the second guard, with its own numbers and its signature move.
        $this->dice->then(self::SEED);
        $run = $this->next($run);
        $fight = $run->fight;
        self::assertNotNull($fight);
        self::assertSame([6, 'bakalar-boss'], [$run->step, $fight->enemyId]);
        $stats = $this->bossRules()->boss($boss);
        self::assertSame([$stats->health, $stats->attack, $stats->defense], [$fight->enemy->health, $fight->enemy->attack, $fight->enemy->defense]);
        self::assertSame(SignatureMove::WarnedStrike, $fight->boss?->move());
        self::assertTrue($fight->noFallBack);

        $run = $this->winFight($run);
        self::assertSame(RunStatus::Won, $run->status);
        self::assertSame($before->patrolsLeft - 1, $this->state()->patrolsLeft, 'Still one patrol for the whole run.');
        self::assertFalse($this->state()->runOpen);
        $this->assertRunRefused(RunRefusal::RunStale, fn () => $this->next($run));
        self::assertStringContainsString('Run started', $this->log());
        self::assertStringContainsString('"result":"won"', $this->log());
    }

    public function testHealthCarriesFromFightToFightAndBandagesWork(): void
    {
        $this->atBakalar();
        $this->quietBoard();
        $run = $this->toFight($this->start());
        $fight = $run->fight;
        self::assertNotNull($fight);
        $state = $this->state();
        $full = $state->maxHealth;
        $supplies = $state->supplies;

        // Two rounds: the player misses and the dog team hits at the top swing.
        $hit = $this->combatRules()->damage($fight->enemy->attack, $state->stats->defense, 125, -$state->stats->damageTakenPercent);
        $this->dice->then(100, 1, 125, 100, 1, 125);
        $run = $this->move($run, Move::Attack);
        $run = $this->move($run, Move::Attack);
        self::assertSame($full - 2 * $hit, $this->state()->health);

        // A Bandage costs supplies and heals, and the dog team misses its answer.
        $rules = $this->combatRules();
        $heal = min($rules->bandageHeal($full), 2 * $hit);
        $this->dice->then(100);
        $run = $this->move($run, Move::Bandage);
        $carried = $full - 2 * $hit + $heal;
        self::assertSame($carried, $this->state()->health);
        self::assertSame($supplies - $rules->bandageCost, $this->state()->supplies);
        self::assertLessThan($full, $carried);

        // Health carries into the next fight, and stays put while the run is open.
        $run = $this->toFight($this->winFight($run));
        self::assertSame('vdv-paratrooper', $run->fight?->enemyId);
        self::assertSame($carried, $run->fight->log[0]->hp, 'The second fight starts at the health the first left.');
        self::assertSame($carried, $this->state()->health);
    }

    public function testFallBackIsOffInARunAndBandageAtFullHealthIsNotAMove(): void
    {
        $this->atBakalar();
        $run = $this->toFight($this->start());

        $this->assertRunRefused(RunRefusal::MoveNotAllowed, fn () => $this->move($run, Move::FallBack));
        $this->assertRunRefused(RunRefusal::MoveNotAllowed, fn () => $this->move($run, Move::Bandage));
        self::assertSame($run->serial, $this->current()->serial, 'Nothing changed.');
        self::assertSame(0, $this->current()->fight?->round);

        $this->dice->then(self::SEED);
        $boss = $this->runs()->startAt($this->playerId, 'bakalar', 6, $this->now);
        $this->assertRunRefused(RunRefusal::MoveNotAllowed, fn () => $this->move($boss, Move::FallBack), 'Not from the boss either.');
    }

    /**
     * Decision 67: Fight it out is on in all four guard fights, two a run, and off in both boss
     * fights. A Fight it out the server gets in a boss fight is refused and changes nothing: a forged
     * form, or one from a page shown before the change, with the boss fight's own serial and round,
     * and a stale one from the guard fight before it. Played a move at a time, the boss falls as
     * before.
     */
    public function testFightItOutIsOnInEveryGuardFightAndOffInEveryBossFight(): void
    {
        $guards = [];
        foreach (['bakalar', 'city-hall'] as $runId) {
            if ($runId === 'bakalar') {
                $this->atBakalar();
            } else {
                $this->db->execute('DELETE FROM players WHERE id = ?', [$this->playerId]);
                $this->atCityHall();
            }
            $this->quietBoard();
            $boss = $this->bossRun($runId);
            $combat = $this->patrols()->combat();
            $run = $this->start($runId);

            // The guards: Fight it out is a move, and the server plays each fight to its end with it.
            $stale = $run;
            for ($number = 0; $number < BossRun::FIGHTS - 1; $number++) {
                $run = $this->toFight($run);
                $guard = $run->fight;
                self::assertNotNull($guard);
                self::assertSame([$boss->fightStep($number), null], [$run->step, $guard->boss]);
                self::assertTrue($combat->allows($guard, Move::FightItOut, $this->state()->fighter()), sprintf('%s, guard %d', $runId, $number + 1));
                $stale = $run;
                $run = $this->winFight($run);
                $lines = array_map(static fn (LogEntry $entry): LogLine => $entry->line, $run->fight->log ?? []);
                self::assertContains(LogLine::FightItOut, $lines, 'Won with Fight it out.');
                $guards[] = $guard->enemyId;
            }

            // The boss: off, and the server refuses it.
            $run = $this->toFight($run);
            $fight = $run->fight;
            self::assertNotNull($fight);
            self::assertSame([$boss->fightStep(BossRun::FIGHTS - 1), $boss->boss], [$run->step, $fight->enemyId]);
            $before = $this->state();
            self::assertFalse($combat->allows($fight, Move::FightItOut, $before->fighter()), $runId);
            $this->assertRunRefused(RunRefusal::MoveNotAllowed, fn () => $this->move($run, Move::FightItOut), 'A forged form, or one from an old page.');
            $this->assertRunRefused(RunRefusal::RunStale, fn () => $this->move($stale, Move::FightItOut), 'The second guard\'s form, resent.');
            $stored = $this->current();
            self::assertSame([$run->serial, $run->step, $fight->toJson()], [$stored->serial, $stored->step, $stored->fight?->toJson()], 'Nothing changed.');
            $after = $this->state();
            self::assertSame([$before->health, $before->supplies, $before->xp], [$after->health, $after->supplies, $after->xp]);
            self::assertSame(0, $this->dice->left(), 'Nothing rolled.');

            self::assertSame(RunStatus::Won, $this->winFight($run)->status, $runId);
        }
        self::assertSame(['dog-team', 'vdv-paratrooper', 'enforcer', 'vdv-paratrooper'], $guards, 'All four guard fights.');
    }

    public function testTheTownGearTheShopPatrolsAndBriefingsWaitForAnOpenRun(): void
    {
        $this->atBakalar();
        $this->states()->setHealth($this->playerId, 60, $this->now);
        $this->start();
        $state = $this->state();
        $latest = $this->patrols()->latest($this->playerId);

        self::assertSame(TownRefusal::RunOpen, $this->aidStation()->blocked($state, $latest));
        self::assertSame(TownRefusal::RunOpen, $this->stash()->blocked($state, $latest));
        self::assertSame(GearRefusal::RunOpen, $this->gear()->blocked($state, $latest));
        self::assertSame(ShopRefusal::RunOpen, $this->shop()->blocked($state, $latest));
        self::assertSame(Refusal::RunOpen, $this->patrols()->blocked($state, $latest, $this->story()));

        $cost = $this->aidStation()->quote($state)->cost;
        $this->assertTownRefused(fn () => $this->aidStation()->heal($this->playerId, $state->supplies, $state->stashed, $cost, $this->now));
        $this->assertTownRefused(fn () => $this->stash()->stash($this->playerId, $state->supplies, $state->stashed, 10, $this->now));
        try {
            $this->patrols()->start($this->playerId, 0, Risk::Patrol, $this->now);
            self::fail('No patrol while the run is open.');
        } catch (PatrolRefused $refused) {
            self::assertSame(Refusal::RunOpen, $refused->refusal);
        }
        $after = $this->state();
        self::assertSame([60, $state->supplies, $state->stashed, $state->patrolsLeft], [$after->health, $after->supplies, $after->stashed, $after->patrolsLeft]);

        // A briefing that came due by the dev tools waits too.
        $this->stories()->setStep($this->playerId, 3, 4, $this->now);
        try {
            (new Briefings($this->db, $this->states(), $this->patrols(), $this->stories(), $this->logger))->open($this->playerId, $this->story()->serial, 4, $this->now);
            self::fail('No briefing while the run is open.');
        } catch (StoryRefused $refused) {
            self::assertSame(StoryRefusal::RunOpen, $refused->refusal);
        }
    }

    public function testNaturalHealingAddsNothingWhileARunIsOpen(): void
    {
        $this->atBakalar();
        $this->quietBoard();
        $this->states()->setHealth($this->playerId, 60, $this->now);
        $run = $this->start();

        $this->advance(3600);
        self::assertSame(60, $this->state()->health, 'An hour in the run brings nothing back.');

        $this->finish($run);
        self::assertSame(60, $this->state()->health, 'Every answer missed.');
        $this->advance(3600);
        self::assertGreaterThan(60, $this->state()->health, 'Once the run is over, health comes back again, from the win.');
    }

    public function testAResentFormADoubleTapOrASecondTabChangesNothing(): void
    {
        $this->atBakalar();
        $patrols = $this->state()->patrolsLeft;
        $run = $this->start();

        $this->assertRunRefused(RunRefusal::RunStale, fn () => $this->start('bakalar', 0), 'A double tap on the town\'s button.');
        $this->assertRunRefused(RunRefusal::RunOpen, fn () => $this->start('bakalar', $run->serial), 'A second tab that knew the run.');
        self::assertSame($patrols - 1, $this->state()->patrolsLeft, 'One patrol.');

        $next = $this->next($run);
        $this->assertRunRefused(RunRefusal::RunStale, fn () => $this->next($run), 'Next, resent.');
        $this->assertRunRefused(RunRefusal::RunStale, fn () => $this->runs()->next($this->playerId, $next->serial, 0, $this->now), 'A step the run has left.');
        self::assertSame(1, $this->current()->step);

        $this->dice->then(self::SEED);
        $fight = $this->next($next);
        $this->dice->then(100, 100);
        $moved = $this->move($fight, Move::Attack);
        $this->assertRunRefused(RunRefusal::RunStale, fn () => $this->move($fight, Move::Attack), 'The move, resent.');
        $this->assertRunRefused(RunRefusal::RunStale, fn () => $this->runs()->move($this->playerId, $moved->serial, 0, Move::Attack, $this->now), 'A round the fight has left.');
        self::assertSame(1, $this->current()->fight?->round);
        self::assertSame(0, $this->dice->left(), 'Nothing rolled twice.');

        $this->assertRunRefused(RunRefusal::RunStale, fn () => $this->runs()->takeGear($this->playerId, $moved->serial, DropStatus::Packed, 0, $this->now), 'No gear waits.');
        $other = $this->makePlayer(email: 'bo@example.com', name: 'Bo')->id;
        $this->assertRunRefused(RunRefusal::RunStale, fn () => $this->runs()->move($other, $moved->serial, 1, Move::Attack, $this->now), 'Another player can\'t play it.');
    }

    public function testARunWaitsForAnOpenFightOrEventAndNeedsAPatrolHealthAndTheDay(): void
    {
        $this->playerId = $this->makePlayer(story: StoryStart::None)->id;
        $this->assertRunRefused(RunRefusal::NightFirst, fn () => $this->start());
        $this->db->execute('DELETE FROM players WHERE id = ?', [$this->playerId]);

        $this->atBakalar();
        // A fight: no event, a role, a side, the enemy, then the seed.
        $this->dice->then(100, 23, 1, 0, self::SEED);
        $patrol = $this->patrols()->start($this->playerId, 0, Risk::Patrol, $this->now);
        self::assertSame(PatrolStatus::Fight, $patrol->status);
        $this->assertRunRefused(RunRefusal::FightOpen, fn () => $this->start());
        $this->db->execute('DELETE FROM patrols WHERE player_id = ?', [$this->playerId]);

        // An event: the event roll, then the first event.
        $this->dice->then(1, 0);
        self::assertSame(PatrolStatus::Event, $this->patrols()->start($this->playerId, 0, Risk::Patrol, $this->now)->status);
        $this->assertRunRefused(RunRefusal::EventOpen, fn () => $this->start());
        $this->db->execute('DELETE FROM patrols WHERE player_id = ?', [$this->playerId]);

        $this->states()->setOutUntilReset($this->playerId, true, $this->now);
        $this->assertRunRefused(RunRefusal::OutUntilReset, fn () => $this->start());
        $this->states()->setOutUntilReset($this->playerId, false, $this->now);

        $this->states()->setPatrolsLeft($this->playerId, 0, $this->now);
        $this->assertRunRefused(RunRefusal::NoPatrolsLeft, fn () => $this->start());
        $this->states()->setPatrolsLeft($this->playerId, 1, $this->now);

        $this->states()->setHealth($this->playerId, 0, $this->now);
        $this->assertRunRefused(RunRefusal::NoHealth, fn () => $this->start());
        $this->states()->setHealth($this->playerId, 10, $this->now);

        $run = $this->start();
        self::assertSame(0, $this->state()->patrolsLeft, 'Its last patrol.');
        self::assertSame(0, $this->dice->left());
        $this->assertRunRefused(RunRefusal::RunOpen, fn () => $this->start('bakalar', $run->serial), 'One run at a time.');
    }

    // The end -------------------------------------------------------------------------------------

    public function testALossIsTheUsualLossAndTheNextTryStartsFromTheFirstCard(): void
    {
        $this->atBakalar();
        $this->quietBoard();
        $carried = $this->state()->supplies;
        $run = $this->loseFight($this->toFight($this->start()));

        self::assertSame(RunStatus::Lost, $run->status);
        self::assertSame(FightStatus::Lost, $run->fight?->status);
        self::assertSame([0, -$carried], [$run->changes->xp, $run->changes->supplies]);
        $state = $this->state();
        self::assertSame([0, 0, true, false], [$state->health, $state->supplies, $state->outUntilReset, $state->runOpen], 'The usual loss.');
        self::assertSame(2, $this->gearRows(), 'A loss never takes gear.');
        self::assertFalse($this->story()->bakalarBeaten);
        $this->assertRunRefused(RunRefusal::OutUntilReset, fn () => $this->start('bakalar', $run->serial));
        self::assertStringContainsString('"result":"lost"', $this->log());

        // A second wind works after it, and the next try starts from the first card.
        $boards = $this->boards($this->states(), $this->balance());
        self::assertSame(WindNews::FromBoard, $boards->giveWindAs($this->playerId, WindNews::FromBoard, $this->now));
        $winds = new SecondWinds($this->db, $this->states(), $this->patrols(), $boards, $this->logger);
        $winds->use($this->playerId, $state->gameDay, 1, $this->now);
        self::assertFalse($this->state()->outUntilReset);

        $again = $this->start('bakalar', $run->serial);
        self::assertSame([RunStatus::Open, 0, null], [$again->status, $again->step, $again->fight]);
        self::assertSame([0, 0], [$again->changes->xp, $again->changes->supplies], 'The new try owes nothing to the last.');
    }

    public function testTheBakalarWinPaysOnceAndOpensTheLastSet(): void
    {
        $this->atBakalar();
        $this->quietBoard();
        $this->states()->setXp($this->playerId, 4000, $this->now);
        $before = $this->state();
        $stats = $this->bossRules()->boss($this->bossRun('bakalar'));

        $run = $this->winRun();

        self::assertSame([$stats->xp, $stats->supplies], [$run->changes->xp, $run->changes->supplies], 'The boss\'s XP and supplies, at Patrol\'s pay.');
        $state = $this->state();
        self::assertSame($before->xp + $stats->xp, $state->xp);
        self::assertSame($before->supplies + $stats->supplies, $state->supplies);
        self::assertSame($before->fightsWon + 1, $state->fightsWon);
        self::assertSame([8, 9], [$run->levelUp?->from, $run->levelUp?->to], 'The win crosses the mark for level 9.');
        self::assertSame(9, $state->level);

        self::assertSame(['bakalar-weapon', DropStatus::Packed], [$run->gear?->itemId, $run->gear?->status]);
        self::assertSame(['bakalar-weapon'], array_map(static fn (OwnedItem $owned): string => $owned->item->id, $state->inventory->pack));
        self::assertSame(WindNews::FromBoss, $run->wind);
        self::assertSame(1, $this->boards($this->states())->current($this->playerId, $state->gameDay)->secondWinds);

        $story = $this->story();
        self::assertTrue($story->bakalarBeaten);
        self::assertFalse($story->cityHallBeaten);
        self::assertSame(5, $this->runs()->rules()->openSet($story), 'The last set opens.');
        self::assertSame('bakalar-won', $this->runs()->rules()->currentOrderFile($story), 'The win\'s order is the current order.');
        self::assertSame('city-hall', $this->runs()->rules()->townRun($story)?->id);

        // Nothing pays twice: not a resent move, a reload or a new start.
        $fight = $run->fight;
        self::assertNotNull($fight);
        $this->assertRunRefused(RunRefusal::RunStale, fn () => $this->runs()->move($this->playerId, $run->serial - 1, $fight->round - 1, Move::Attack, $this->now), 'The winning form, resent.');
        $this->assertRunRefused(RunRefusal::Beaten, fn () => $this->start('bakalar', $run->serial), 'A beaten boss is never fought again.');
        $this->assertRunRefused(RunRefusal::Beaten, fn () => $this->runs()->startAt($this->playerId, 'bakalar', 0, $this->now));
        $after = $this->state();
        self::assertSame([$state->xp, $state->supplies, 1], [$after->xp, $after->supplies, count($after->inventory->pack)]);
        self::assertSame(1, substr_count($this->log(), '"result":"won"'));
    }

    public function testTheBakalarWinPostsOnceAfterItsLevelUp(): void
    {
        $picks = $this->postEvents();
        $this->atBakalar();
        $this->quietBoard();
        $this->states()->setXp($this->playerId, 4000, $this->now);

        $picks->then(3, 5);
        $run = $this->winRun();

        self::assertSame([['level-up', 9], ['bakalar-beaten', null]], $this->eventPosts($this->playerId), 'The level-up first, then the win, in the same move.');
        self::assertSame([[0, EventPosts::PICK_MAX], [0, EventPosts::PICK_MAX]], $picks->asked);
        self::assertSame([3, 5], array_map(static fn (array $row): mixed => $row['pick'], $this->db->fetchAll('SELECT pick FROM net_posts ORDER BY id')));

        // Nothing posts twice: not a resent move, a new start or the dev tools.
        $fight = $run->fight;
        self::assertNotNull($fight);
        $this->assertRunRefused(RunRefusal::RunStale, fn () => $this->runs()->move($this->playerId, $run->serial - 1, $fight->round - 1, Move::Attack, $this->now));
        $this->assertRunRefused(RunRefusal::Beaten, fn () => $this->start('bakalar', $run->serial));
        $this->runs()->setBeaten($this->playerId, 'bakalar', false, $this->now);
        $this->runs()->setBeaten($this->playerId, 'bakalar', true, $this->now);
        $this->runs()->free($this->playerId, true, $this->now);
        self::assertCount(2, $this->eventPosts($this->playerId));
    }

    public function testTheCityHallWinIsOnePostForTheWinAndColumbusFreed(): void
    {
        $picks = $this->postEvents();
        $this->atCityHall();
        $this->quietBoard();

        $picks->then(1, 2);
        $this->winRun('city-hall');

        $wins = array_values(array_filter($this->eventPosts($this->playerId), static fn (array $post): bool => $post[0] !== 'level-up'));
        self::assertSame([['columbus-freed', null]], $wins, 'One post for both.');
        self::assertCount(count($this->eventPosts($this->playerId)), $picks->asked, 'One roll for each post.');
    }

    public function testABossWinWithEventPostsOffPostsNothing(): void
    {
        $picks = $this->postEvents();
        $this->atBakalar();
        $this->quietBoard();
        (new Posts($this->db))->setEventPosts($this->playerId, false, $this->now);
        $this->states()->setXp($this->playerId, 4000, $this->now);

        $run = $this->winRun();

        self::assertSame(9, $run->levelUp?->to);
        self::assertSame([], $this->eventPosts($this->playerId));
        self::assertSame([], $picks->asked);
    }

    public function testASecondBossWindAtTwoSaysSoAndTheCityHallWinFreesColumbusForThatPlayerOnly(): void
    {
        $other = $this->makePlayer(email: 'bo@example.com', name: 'Bo')->id;
        $this->atCityHall();
        $this->quietBoard();
        $boards = $this->boards($this->states());
        $boards->giveWindAs($this->playerId, WindNews::FromBoard, $this->now);
        $boards->giveWindAs($this->playerId, WindNews::FromBoard, $this->now);

        $run = $this->winRun('city-hall');

        self::assertSame(['city-hall-armor', DropStatus::Packed], [$run->gear?->itemId, $run->gear?->status]);
        self::assertSame(WindNews::HoldingTwo, $run->wind, 'Two is the most a player holds.');
        $story = $this->story();
        self::assertTrue($story->cityHallBeaten);
        self::assertTrue($this->runs()->rules()->freed($story));
        self::assertNull($this->runs()->rules()->townRun($story), 'No boss button once Columbus is freed.');
        self::assertNull($this->runs()->rules()->currentOrderFile($story), 'No current order.');
        $this->assertRunRefused(RunRefusal::Beaten, fn () => $this->start('city-hall', $run->serial));

        self::assertFalse($this->runs()->rules()->freed($this->stories()->current($other)), 'Only for the player who won.');
    }

    public function testAFullPackHoldsTheBossGearUntilThereIsRoom(): void
    {
        $this->atBakalar();
        $this->quietBoard();
        $rows = [];
        foreach (range(1, 10) as $item) {
            $rows[] = $this->give('makarov-pm');
        }
        $before = $this->state();
        $stats = $this->bossRules()->boss($this->bossRun('bakalar'));

        $run = $this->winRun();

        self::assertSame(['bakalar-weapon', DropStatus::Waiting], [$run->gear?->itemId, $run->gear?->status]);
        self::assertTrue($run->gearWaiting());
        $state = $this->state();
        self::assertTrue($state->bossGearWaiting);
        self::assertSame($before->supplies + $stats->supplies, $state->supplies, 'The rest of the win is paid now.');
        self::assertTrue($this->story()->bakalarBeaten);
        self::assertSame(12, $this->gearRows(), 'Not in the pack yet.');

        // Nothing else starts while it waits.
        try {
            $this->patrols()->start($this->playerId, 0, Risk::Patrol, $this->now);
            self::fail('No patrol while the boss gear waits.');
        } catch (PatrolRefused $refused) {
            self::assertSame(Refusal::BossGearWaiting, $refused->refusal);
        }

        // It can't be packed, or worn, which packs what is worn, until there is room.
        $weapon = $state->inventory->worn(Slot::Weapon);
        self::assertNotNull($weapon);
        $this->assertRunRefused(RunRefusal::PackFull, fn () => $this->runs()->takeGear($this->playerId, $run->serial, DropStatus::Packed, 0, $this->now));
        $this->assertRunRefused(RunRefusal::PackFull, fn () => $this->runs()->takeGear($this->playerId, $run->serial, DropStatus::Worn, $weapon->id, $this->now));
        $this->assertRunRefused(RunRefusal::RunStale, fn () => $this->runs()->takeGear($this->playerId, $run->serial, DropStatus::Worn, 0, $this->now), 'Not what the page showed worn.');

        // Leaving a pack item makes room. Then wearing it packs the old weapon.
        $this->gear()->leave($this->playerId, $rows[0], 'makarov-pm', $this->now);
        $worn = $this->runs()->takeGear($this->playerId, $run->serial, DropStatus::Worn, $weapon->id, $this->now);
        self::assertSame(DropStatus::Worn, $worn->gear?->status);
        $after = $this->state();
        self::assertFalse($after->bossGearWaiting);
        self::assertSame('bakalar-weapon', $after->inventory->worn(Slot::Weapon)?->item->id);
        self::assertSame(10, $after->inventory->packCount(), 'The old weapon went in the pack.');
        $this->assertRunRefused(RunRefusal::RunStale, fn () => $this->runs()->takeGear($this->playerId, $worn->serial, DropStatus::Packed, 0, $this->now), 'Once.');

        $this->expectException(\InvalidArgumentException::class);
        $this->runs()->takeGear($this->playerId, $worn->serial, DropStatus::Left, 0, $this->now);
    }

    public function testBossGearCanNotBeSoldToDutchOrLeftBehind(): void
    {
        $this->atBakalar();
        $this->quietBoard();
        $this->winRun();
        $state = $this->state();
        $boss = $state->inventory->pack[0] ?? null;
        self::assertNotNull($boss);
        self::assertSame('bakalar-weapon', $boss->item->id);
        self::assertTrue($boss->item->isBoss());

        try {
            $this->gear()->leave($this->playerId, $boss->id, 'bakalar-weapon', $this->now);
            self::fail('Boss gear can\'t be left.');
        } catch (GearRefused $refused) {
            self::assertSame(GearRefusal::BossGear, $refused->refusal);
        }
        try {
            $this->shop()->sell($this->playerId, $boss->id, 'bakalar-weapon', $state->supplies, $this->now);
            self::fail('Dutch doesn\'t buy boss gear.');
        } catch (ShopRefused $refused) {
            self::assertSame(ShopRefusal::BossGear, $refused->refusal);
        }
        self::assertSame(3, $this->gearRows());
        self::assertSame($state->supplies, $this->state()->supplies);
        self::assertNotContains('bakalar-weapon', array_map(static fn (GearItem $item): string => $item->id, $this->shop()->shelf()), 'Dutch doesn\'t sell it either.');

        // It can be worn like any gear.
        $weapon = $state->inventory->worn(Slot::Weapon);
        self::assertNotNull($weapon);
        $worn = $this->gear()->wear($this->playerId, $boss->id, 'bakalar-weapon', $weapon->id, $this->now);
        self::assertSame('bakalar-weapon', $worn->worn(Slot::Weapon)?->item->id);
    }

    // The board, backgrounds and the signature moves ------------------------------------------------

    public function testEveryFightOfARunCountsOnTheBoard(): void
    {
        $this->atBakalar();
        $this->boards($this->states())->setBoard($this->playerId, ['wins', 'stash', 'events'], $this->now);
        $before = $this->state()->supplies;
        $stats = $this->bossRules()->boss($this->bossRun('bakalar'));

        $run = $this->winRun();

        self::assertSame(['wins'], $run->board->finished, 'The two guards and the boss: three wins.');
        $pay = $this->boards($this->states())->rules()->pay('wins');
        self::assertSame($pay, $run->board->pay);
        self::assertSame($before + $stats->supplies + $pay, $this->state()->supplies);
    }

    public function testACopMayMoveFirstAndAHunterGetsTheirShareOfTheWin(): void
    {
        $this->atBakalar(background: Background::Cop);
        $run = $this->next($this->start());
        self::assertNull($run->fight, 'The second card.');
        $this->dice->then(self::SEED, 1);
        $run = $this->next($run);
        self::assertTrue($run->fight?->firstMove, 'The cop rolled, and moved first.');
        self::assertSame(0, $this->dice->left());
        $this->db->execute('DELETE FROM players WHERE id = ?', [$this->playerId]);

        $this->atBakalar(background: Background::Hunter);
        $this->quietBoard();
        $before = $this->state()->supplies;
        $stats = $this->bossRules()->boss($this->bossRun('bakalar'));
        $percent = $this->balance()->int('backgrounds.hunter.supplies_percent');

        $run = $this->winRun();

        $share = intdiv(2 * $stats->supplies * (100 + $percent) + 100, 200);
        self::assertSame([$stats->xp, $share], [$run->changes->xp, $run->changes->supplies]);
        self::assertSame($before + $share, $this->state()->supplies);
    }

    public function testInARunTheWarnedStrikeComesTheRoundAfterItsWarningAndCoverBlocksMostOfIt(): void
    {
        $this->atBakalar();
        $this->dice->then(self::SEED);
        $this->runs()->startAt($this->playerId, 'bakalar', 6, $this->now);
        $run = $this->runs()->forceSignature($this->playerId, $this->now);
        self::assertTrue($run->fight->boss->force ?? false);
        $state = $this->state();

        // The warning comes in place of the boss's attack, with no roll for it.
        $this->dice->then(100);
        $run = $this->move($run, Move::Attack);
        self::assertTrue($run->fight?->warned());
        self::assertSame($state->health, $this->state()->health);

        // Take cover: the strike lands with only its swing, mostly blocked.
        $fight = $run->fight;
        $signature = $this->bossRules()->signature($this->bossRun('bakalar'));
        $full = $this->combatRules()->damage($fight->enemy->attack, $state->stats->defense, 100, $signature->strikePercent - 100 - $state->stats->damageTakenPercent);
        $blocked = max(1, intdiv(2 * $full * (100 - $signature->coverBlockPercent) + 100, 200));
        $this->dice->then(100);
        $run = $this->move($run, Move::TakeCover);
        $strikes = array_values(array_filter($run->fight->log ?? [], static fn (LogEntry $entry): bool => $entry->line === LogLine::StrikeCover));
        self::assertCount(1, $strikes);
        self::assertSame($blocked, $strikes[0]->dmg);
        self::assertSame($state->health - $blocked, $this->state()->health);
        self::assertLessThan($full, $blocked);
        self::assertSame(0, $this->dice->left());
    }

    public function testInARunTheExtraGuardFiresForItsRoundsThenLeaves(): void
    {
        $this->atCityHall();
        $this->dice->then(self::SEED);
        $this->runs()->startAt($this->playerId, 'city-hall', 6, $this->now);
        $run = $this->runs()->forceSignature($this->playerId, $this->now);
        $health = $this->state()->health;
        $signature = $this->bossRules()->signature($this->bossRun('city-hall'));

        // The call takes the boss's turn. Then the guard fires every round, through cover, and the boss misses.
        $this->dice->then(100);
        $run = $this->move($run, Move::Attack);
        self::assertSame($signature->guardRounds, $run->fight?->guardLeft());
        self::assertSame($health, $this->state()->health, 'The call takes the boss\'s turn.');
        $this->assertRunRefused(RunRefusal::MoveNotAllowed, fn () => $this->runs()->forceSignature($this->playerId, $this->now), 'The guard comes once a fight.');
        for ($round = 1; $round <= $signature->guardRounds; $round++) {
            $this->dice->then(100);
            $run = $this->move($run, Move::TakeCover);
            self::assertSame($health - $round * $signature->guardDamage, $this->state()->health);
        }
        self::assertSame(0, $run->fight?->guardLeft());
        $lines = array_map(static fn (LogEntry $entry): LogLine => $entry->line, $run->fight->log);
        self::assertCount(1, array_keys($lines, LogLine::GuardCall, true));
        self::assertCount($signature->guardRounds, array_keys($lines, LogLine::GuardFires, true));
        self::assertCount(1, array_keys($lines, LogLine::GuardLeaves, true));
        self::assertSame(0, $this->dice->left());
    }

    // The dev tools -------------------------------------------------------------------------------

    public function testTheDevToolsStartARunAtAnyStepAndSetTheBosses(): void
    {
        $this->atBakalar();
        $patrols = $this->state()->patrolsLeft;
        $runs = $this->runs();

        $this->dice->then(self::SEED);
        $guard = $runs->startAt($this->playerId, 'bakalar', 5, $this->now);
        self::assertSame([5, 'vdv-paratrooper'], [$guard->step, $guard->fight?->enemyId]);
        $card = $runs->startAt($this->playerId, 'bakalar', 3, $this->now);
        self::assertSame([3, null], [$card->step, $card->fight], 'The open run is dropped.');
        self::assertSame($patrols, $this->state()->patrolsLeft, 'The dev tools use no patrol.');
        try {
            $runs->startAt($this->playerId, 'bakalar', 7, $this->now);
            self::fail('No step 7.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('Run bakalar has steps 0 to 6.', $exception->getMessage());
        }

        // The next boss turn: kept for the boss fight when it starts.
        $runs->forceSignature($this->playerId, $this->now);
        self::assertTrue($this->current()->nextSignature);

        // Beaten or not, with nothing paid. City Hall beaten needs Bakalar beaten.
        $before = $this->state();
        $story = $runs->setBeaten($this->playerId, 'city-hall', true, $this->now);
        self::assertSame([true, true], [$story->bakalarBeaten, $story->cityHallBeaten]);
        self::assertNull($runs->current($this->playerId), 'The open run is dropped.');
        $story = $runs->setBeaten($this->playerId, 'bakalar', false, $this->now);
        self::assertSame([false, false], [$story->bakalarBeaten, $story->cityHallBeaten]);
        $story = $runs->setBeaten($this->playerId, 'bakalar', true, $this->now);
        self::assertSame([true, false], [$story->bakalarBeaten, $story->cityHallBeaten]);

        // Free Columbus, take it back, and forget the bosses.
        $story = $runs->free($this->playerId, true, $this->now);
        self::assertTrue($runs->rules()->freed($story));
        self::assertSame([4, 5], [$story->briefingsHad, $runs->rules()->setsFound($story)]);
        $story = $runs->free($this->playerId, false, $this->now);
        self::assertSame([true, false], [$story->bakalarBeaten, $story->cityHallBeaten]);
        $after = $this->state();
        self::assertSame([$before->xp, $before->supplies, 2], [$after->xp, $after->supplies, $this->gearRows()], 'The dev tools pay nothing.');
        self::assertSame(0, $this->boards($this->states())->current($this->playerId, $after->gameDay)->secondWinds);

        // A run played, then the bosses forgotten.
        $this->states()->setLevel($this->playerId, 10, $this->now);
        $this->winRun('city-hall');
        self::assertNotNull($runs->current($this->playerId));
        $story = $runs->reset($this->playerId, $this->now);
        self::assertSame([false, false], [$story->bakalarBeaten, $story->cityHallBeaten]);
        self::assertNull($runs->current($this->playerId), 'No run, open or played.');
        self::assertSame('bakalar', $runs->rules()->townRun($story)?->id);
    }

    // After City Hall ------------------------------------------------------------------------------

    public function testAfterCityHallEveryPatrolFightIsAHoldoutThatPaysItsShare(): void
    {
        $this->atCityHall();
        $this->quietBoard();
        $holdouts = $this->bossRules()->holdouts;
        $grown = $this->combatRules()->enemy(Role::Rifleman, 10);

        // Before City Hall, the motor rifleman comes at full strength.
        $this->dice->then(100, 23, 1, 0, self::SEED);
        $patrol = $this->patrols()->start($this->playerId, 0, Risk::Patrol, $this->now);
        self::assertSame('motor-rifleman', $patrol->fight?->enemyId);
        self::assertFalse($patrol->fight->holdout);
        self::assertSame([$grown->health, $grown->attack], [$patrol->fight->enemy->health, $patrol->fight->enemy->attack]);
        $this->db->execute('DELETE FROM patrols WHERE player_id = ?', [$this->playerId]);

        $this->runs()->free($this->playerId, true, $this->now);
        $this->dice->then(100, 23, 1, 0, self::SEED);
        $patrol = $this->patrols()->start($this->playerId, 0, Risk::Patrol, $this->now);
        $fight = $patrol->fight;
        self::assertNotNull($fight);
        self::assertTrue($fight->holdout);
        $weak = $holdouts->weaken($grown);
        self::assertSame([$weak->health, $weak->attack, $grown->defense], [$fight->enemy->health, $fight->enemy->attack, $fight->enemy->defense]);
        self::assertLessThan($grown->health, $fight->enemy->health);

        // The win pays the holdout's share of the enemy's XP and supplies.
        $before = $this->state();
        $stats = $this->state()->stats;
        $damage = $this->combatRules()->damage($stats->attack, $fight->enemy->defense, 125, $stats->damagePercent);
        $rounds = intdiv($fight->enemyHealth + $damage - 1, $damage);
        for ($round = 1; $round <= $rounds; $round++) {
            $this->dice->then(1, 125, ...($round < $rounds ? [100] : []));
        }
        $this->dice->then(2);
        $won = $this->patrols()->move($this->playerId, $patrol->serial, 0, Move::FightItOut, $this->now);
        self::assertSame(PatrolStatus::Won, $won->status);
        self::assertSame([$weak->xp, $weak->supplies], [$won->changes->xp, $won->changes->supplies]);
        self::assertSame($before->xp + $weak->xp, $this->state()->xp, 'XP goes on past level 10.');
        self::assertSame(10, $this->state()->level);
        self::assertSame(0, $this->dice->left());
    }

    public function testDeletingAPlayerDeletesTheirRun(): void
    {
        $this->atBakalar();
        $this->start();
        self::assertSame(1, $this->rows('player_runs'));

        $this->db->execute('DELETE FROM players WHERE id = ?', [$this->playerId]);

        self::assertSame(0, $this->rows('player_runs'));
    }

    // Helpers -------------------------------------------------------------------------------------

    /**
     * A player at $level with the last briefing had and the first four sets found: Bakalar is open.
     */
    private function atBakalar(int $level = 8, Background $background = Background::Mechanic): void
    {
        $this->playerId = $this->makePlayer(background: $background, story: StoryStart::Night)->id;
        $this->stories()->setStep($this->playerId, 4, 4, $this->now);
        $this->states()->setLevel($this->playerId, $level, $this->now);
    }

    /**
     * A player at level 10 with Bakalar beaten and every set found: City Hall is open.
     */
    private function atCityHall(): void
    {
        $this->playerId = $this->makePlayer()->id;
        $this->states()->setLevel($this->playerId, 10, $this->now);
    }

    private function quietBoard(): void
    {
        $this->boards($this->states())->setBoard($this->playerId, self::QUIET_BOARD, $this->now);
    }

    /**
     * Start a run, with the serial of the player's last run unless $serial says otherwise.
     */
    private function start(string $runId = 'bakalar', ?int $serial = null): PlayerRun
    {
        return $this->runs()->start($this->playerId, $serial ?? ($this->runs()->current($this->playerId)->serial ?? 0), $runId, $this->now);
    }

    private function next(PlayerRun $run): PlayerRun
    {
        return $this->runs()->next($this->playerId, $run->serial, $run->step, $this->now);
    }

    private function move(PlayerRun $run, Move $move): PlayerRun
    {
        return $this->runs()->move($this->playerId, $run->serial, $run->fight->round ?? 0, $move, $this->now);
    }

    private function current(): PlayerRun
    {
        $run = $this->runs()->current($this->playerId);
        self::assertNotNull($run);

        return $run;
    }

    /**
     * Next through the cards, or from a won guard fight, to the run's next fight, which starts: its
     * seed is its only roll.
     */
    private function toFight(PlayerRun $run): PlayerRun
    {
        $boss = $this->bossRun($run->runId);
        while ($run->fight === null || !$run->fight->isOpen()) {
            if ($boss->fightAt($run->step + 1) !== null) {
                $this->dice->then(self::SEED);
            }
            $run = $this->next($run);
        }

        return $run;
    }

    /**
     * Win the open fight: every shot hits at the top swing, and every answer misses. A guard falls to
     * one Fight it out, and the boss to one Attack a round, since Fight it out is off against a boss
     * (decision 67). The warned-strike boss doesn't warn. The extra-guard boss calls its guard under
     * the line, with no roll, in place of its attack.
     */
    private function winFight(PlayerRun $run): PlayerRun
    {
        $fight = $run->fight;
        self::assertNotNull($fight);
        $stats = $this->state()->stats;
        $damage = $this->combatRules()->damage($stats->attack, $fight->enemy->defense, 125, $stats->damagePercent);
        $health = $fight->enemyHealth;
        $called = $fight->boss->guardCalled ?? false;
        while (true) {
            $this->dice->then(1, 125);
            $health -= $damage;
            if ($health <= 0) {
                break;
            }
            $boss = $fight->boss;
            if ($boss?->move() === SignatureMove::WarnedStrike) {
                $this->dice->then(100, 100);
            } elseif ($boss !== null && !$called && $boss->signature->underLine($health, $fight->enemy->health)) {
                $called = true;
            } else {
                $this->dice->then(100);
            }
        }

        if ($fight->boss === null) {
            $won = $this->runs()->move($this->playerId, $run->serial, $fight->round, Move::FightItOut, $this->now);
        } else {
            $won = $run;
            while ($won->fight?->isOpen() ?? false) {
                $won = $this->move($won, Move::Attack);
            }
        }
        self::assertSame(FightStatus::Won, $won->fight?->status);
        self::assertSame(0, $this->dice->left(), 'Every roll used.');

        return $won;
    }

    /**
     * Lose the open guard fight with Fight it out: every shot misses, and the guard hits every
     * time at the top swing.
     */
    private function loseFight(PlayerRun $run): PlayerRun
    {
        $fight = $run->fight;
        self::assertNotNull($fight);
        self::assertNull($fight->boss);
        $state = $this->state();
        $hit = $this->combatRules()->damage($fight->enemy->attack, $state->stats->defense, 125, -$state->stats->damageTakenPercent);
        for ($health = $state->health; $health > 0; $health -= $hit) {
            $this->dice->then(100, 1, 125);
        }

        $lost = $this->runs()->move($this->playerId, $run->serial, $fight->round, Move::FightItOut, $this->now);
        self::assertSame(0, $this->dice->left(), 'Every roll used.');

        return $lost;
    }

    /**
     * Start a run and win it, every fight.
     */
    private function winRun(string $runId = 'bakalar'): PlayerRun
    {
        return $this->finish($this->start($runId));
    }

    /**
     * Win the rest of the run, every fight.
     */
    private function finish(PlayerRun $run): PlayerRun
    {
        while ($run->isOpen()) {
            $run = $this->winFight($this->toFight($run));
        }
        self::assertSame(RunStatus::Won, $run->status);

        return $run;
    }

    /**
     * Give the player an item with the dev tools. Returns its row id.
     */
    private function give(string $itemId): int
    {
        $pack = $this->gear()->give($this->playerId, $itemId, $this->now)->pack;
        $last = $pack[count($pack) - 1] ?? null;
        self::assertNotNull($last);

        return $last->id;
    }

    private function gearRows(): int
    {
        return count($this->db->fetchAll('SELECT id FROM player_gear WHERE player_id = ?', [$this->playerId]));
    }

    /**
     * @param \Closure(): mixed $action
     */
    private function assertRunRefused(RunRefusal $refusal, \Closure $action, string $message = ''): void
    {
        try {
            $action();
            self::fail('Expected the refusal ' . $refusal->name . ($message === '' ? '' : ': ' . $message));
        } catch (RunRefused $refused) {
            self::assertSame($refusal, $refused->refusal, $message);
        }
    }

    /**
     * @param \Closure(): mixed $action
     */
    private function assertTownRefused(\Closure $action): void
    {
        try {
            $action();
            self::fail('Expected the refusal RunOpen');
        } catch (TownRefused $refused) {
            self::assertSame(TownRefusal::RunOpen, $refused->refusal);
        }
    }

    private function bossRun(string $runId): BossRun
    {
        return $this->runs()->run($runId) ?? self::fail('No run ' . $runId);
    }

    private function runs(): BossRuns
    {
        $balance = $this->balance();
        $catalog = Catalog::load(self::ROOT . '/config');
        $states = $this->states();
        $patrols = $this->patrols();

        return new BossRuns($this->db, $states, $patrols, $this->stories($balance), $this->boards($states, $balance), $this->bossRules(), $catalog, $patrols->combat(), $this->logger, $this->eventPosts);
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

    private function bossRules(): BossRules
    {
        return BossRules::fromBalance($this->balance(), Catalog::load(self::ROOT . '/config')->story());
    }

    private function combatRules(): CombatRules
    {
        return CombatRules::fromBalance($this->balance());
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
            $this->bossRules()->holdouts,
        );
    }

    private function aidStation(): AidStation
    {
        return new AidStation($this->db, $this->states(), $this->patrols(), $this->logger);
    }

    private function stash(): Stash
    {
        return new Stash($this->db, $this->states(), $this->patrols(), $this->boards($this->states()), $this->logger);
    }

    private function gear(): PlayerGear
    {
        return new PlayerGear($this->db, $this->states(), $this->patrols(), $this->logger);
    }

    private function shop(): Shop
    {
        $states = $this->states();

        return new Shop($this->db, $states, $this->patrols(), ShopRules::fromBalance($this->balance(), $states->armory()->rules()), $this->logger);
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

    private function log(): string
    {
        $log = is_file($this->logger->path()) ? file_get_contents($this->logger->path()) : false;

        return $log === false ? '' : $log;
    }
}
