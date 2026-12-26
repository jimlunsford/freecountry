<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Game;

use FreeCountry\Account\Background;
use FreeCountry\App;
use FreeCountry\Balance\Balance;
use FreeCountry\Config\ConfigLoader;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\SignatureMove;
use FreeCountry\Game\Patrol\PatrolRules;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Game\Story\BossRules;
use FreeCountry\Game\Story\BossRun;
use FreeCountry\Game\Story\BossRuns;
use FreeCountry\Game\Story\PlayerRun;
use FreeCountry\Http\Response;
use FreeCountry\Tests\Support\AccountTestCase;
use FreeCountry\Tests\Support\ArraySessionStore;
use FreeCountry\Tests\Support\Browser;
use FreeCountry\Tests\Support\FakeHttpClient;
use FreeCountry\Tests\Support\ScriptedDice;
use FreeCountry\Tests\Support\StoryStart;

/**
 * The boss runs through whole requests, with the sample content and scripted dice: the town's boss
 * button, a run's cards, fights and result, the warning in the log, Fight it out off against a boss,
 * the loss, the win cards, the town after each boss, Harlan's corner, the boss gear with a full pack,
 * and the run dev tools. The test clock starts at 1000 EST on Dec 3, 2026.
 */
final class RunFlowTest extends AccountTestCase
{
    private const SEED = 4242;

    /** An event post's roll: its pick, which picks its line on the net. */
    private const POST_PICK = 0;

    /** Fight it out's button where it can be played: a guard fight. */
    private const FIGHT_IT_OUT_ON = 'name="move" value="fight-it-out"><span class="btn__label"><span>Fight it out</span><span class="btn__note">Attack until it ends</span>';

    /** Fight it out's button in a boss fight: off, saying why (decision 67). */
    private const FIGHT_IT_OUT_OFF = 'name="move" value="fight-it-out" disabled><span class="btn__label"><span>Fight it out</span><span class="btn__note">No fighting it out with a boss</span>';

    private ScriptedDice $dice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dice = new ScriptedDice();
    }

    public function testTheBakalarRunPlaysThroughItsScreensFromTheTownsButton(): void
    {
        $browser = $this->atBakalar();
        $town = $browser->get('/town')->body;
        self::assertStringContainsString('<input type="hidden" name="run" value="bakalar">', $town);
        self::assertStringContainsString('<span>Bakalar</span><span class="btn__note">Uses a patrol</span>', $town);
        self::assertStringContainsString('Placeholder loudspeaker line', $town);
        self::assertStringNotContainsString('after the first run', $town);

        $this->assertRedirect('/run', $browser->post('/run/start', self::fields($town, 'run', 'serial')));
        self::assertSame(14, $this->state()->patrolsLeft, 'One patrol.');
        $this->assertRedirect('/run', $browser->post('/run/start', self::fields($town, 'run', 'serial')), 'A double tap.');
        self::assertSame(14, $this->state()->patrolsLeft);
        self::assertStringContainsString('<span>Bakalar</span><span class="btn__note">Run in progress</span>', $browser->get('/town')->body);

        $card = $browser->get('/run')->body;
        foreach (['<title>Bakalar | Free Country</title>', '1 of 4', 'Placeholder paragraph for bakalar card 1.'] as $text) {
            self::assertStringContainsString($text, $card);
        }
        self::assertStringNotContainsString('A fight comes next', $card);
        $this->assertRedirect('/run', $browser->post('/run/next', self::fields($card, 'serial', 'step')));
        $card = $browser->get('/run')->body;
        self::assertStringContainsString('Placeholder paragraph for bakalar card 2.', $card);
        self::assertStringContainsString('A fight comes next', $card);

        $this->dice->then(self::SEED);
        $this->assertRedirect('/run', $browser->post('/run/next', self::fields($card, 'serial', 'step')), 'A fight opens at its top, on the enemy.');
        $this->assertRedirect('/run', $browser->post('/run/next', self::fields($card, 'serial', 'step')), 'Next, resent.');
        $fight = $browser->get('/run')->body;
        foreach (['Bakalar, fight 1 of 3, round 1', 'Sample enemy (dog-team)', 'value="fall-back" disabled', 'No falling back in a run', self::FIGHT_IT_OUT_ON] as $text) {
            self::assertStringContainsString($text, $fight);
        }
        self::assertLandingSpot($fight);

        $this->winFight($browser);
        $won = $browser->get('/run')->body;
        foreach (['You won', 'Bakalar, fight 1 of 3', 'Guards pay nothing. Your health carries into the next fight.', 'name="step" value="2"'] as $text) {
            self::assertStringContainsString($text, $won);
        }

        // On to the boss: card 3, card 4, the second guard, then the boss.
        $this->toFight($browser);
        $this->winFight($browser);
        $won = $browser->get('/run')->body;
        self::assertStringContainsString('A fight comes next', $won, 'The boss right after the second guard.');
        $this->toFight($browser);
        $boss = $browser->get('/run')->body;
        foreach (['Bakalar, fight 3 of 3, round 1', 'Sample boss (bakalar-boss)', '<span class="feed__chip feed__chip--mark">Boss</span>', '<p class="sr-only">Bakalar, fight 3 of 3, round 1. Boss</p>', 'Placeholder boss contact line.', self::FIGHT_IT_OUT_OFF] as $text) {
            self::assertStringContainsString($text, $boss);
        }

        // The warning: in the threat color, starting with the word, and Take cover says why.
        $this->dice->then(100, 1);
        $this->assertRedirect('/run#last-round', $browser->post('/run/move', self::fields($boss, 'serial', 'round') + ['move' => 'attack']));
        $warned = $browser->get('/run')->body;
        self::assertLandingSpot($warned);
        self::assertStringContainsString('<li class="log__line is-warning">', $warned);
        self::assertStringContainsString('<span class="log__value is-warning">Warning:</span> Placeholder signature move line (warning).', $warned);
        self::assertStringContainsString('Blocks most of the strike that is coming', $warned);
        $this->dice->then(100);
        $browser->post('/run/move', self::fields($warned, 'serial', 'round') + ['move' => 'take-cover']);
        $struck = $browser->get('/run')->body;
        self::assertStringContainsString('Placeholder signature move line (hit_cover).', $struck);
        self::assertStringNotContainsString('Blocks most of the strike that is coming', $struck);
        $this->dice->then(100, 100, 100);
        $browser->post('/run/move', self::fields($struck, 'serial', 'round') + ['move' => 'attack']);

        $stats = $this->bossRules()->boss($this->bossRun());
        $before = $this->state();
        $this->winFight($browser);
        $result = $browser->get('/run')->body;
        foreach ([
            '<title>You won | Free Country</title>',
            sprintf('+%d', $stats->xp),
            sprintf('+%d', $stats->supplies),
            'Boss gear',
            'Sample gear (bakalar-weapon)',
            'Placeholder second wind line (earned_boss).',
            'href="/run/won?run=bakalar&amp;card=1"',
        ] as $text) {
            self::assertStringContainsString($text, $result);
        }
        self::assertSame($before->xp + $stats->xp, $this->state()->xp);
        $browser->get('/run');
        self::assertSame($before->xp + $stats->xp, $this->state()->xp, 'A reload pays nothing.');
        $posts = $this->eventPosts($this->playerId());
        self::assertSame(['bakalar-beaten', null], $posts[count($posts) - 1] ?? null, 'The win posts on the net, after any level-up.');
        self::assertCount(1, array_filter($posts, static fn (array $post): bool => $post[0] === 'bakalar-beaten'), 'Once.');

        // The win cards end with Harlan's new order.
        $first = $browser->get('/run/won?run=bakalar&card=1')->body;
        self::assertStringContainsString('Placeholder paragraph for bakalar-won card 1.', $first);
        $last = $browser->get('/run/won?run=bakalar&card=2')->body;
        self::assertStringContainsString('Placeholder paragraph for bakalar-won card 2.', $last);
        self::assertStringContainsString('New order', $last);
        self::assertStringContainsString('Placeholder order after the first run.', $last);

        // The town after Bakalar: the loudspeaker's new set, the art, the order, and City Hall's wait.
        $town = $browser->get('/town')->body;
        self::assertMatchesRegularExpression('/Placeholder loudspeaker line \d, after the first run\./', $town);
        self::assertStringContainsString('scene-town-after-bakalar', $town);
        self::assertStringContainsString('Placeholder order after the first run.', $town);
        self::assertStringContainsString('<span>City Hall</span><span class="btn__note">Level 10 needed, the last intel first</span>', $town);
        self::assertStringNotContainsString('name="run" value="bakalar"', $town, 'A beaten boss is never fought again.');
        self::assertSame(0, $this->dice->left());
    }

    /**
     * Decision 67: on all four guard fights' screens, two a run, Fight it out is a button to press.
     * On both boss fights' screens it is off and says why. A form for it in a boss fight is refused
     * and changes nothing: a forged one, or one from a page shown before the change, with the boss
     * fight's serial and round, and a stale one from the guard fight before it.
     */
    public function testFightItOutIsOnInEveryGuardFightAndOffInEveryBossFight(): void
    {
        $browser = $this->atBakalar();
        foreach (['bakalar' => ['Bakalar', 8], 'city-hall' => ['City Hall', 10]] as $runId => [$name, $level]) {
            $this->states()->setLevel($this->playerId(), $level, $this->now);
            $run = $this->runs()->run($runId) ?? self::fail('No run ' . $runId);
            $guardPage = '';
            for ($number = 0; $number < BossRun::FIGHTS; $number++) {
                $this->dice->then(self::SEED);
                $this->runs()->startAt($this->playerId(), $runId, $run->fightStep($number), $this->now);
                $page = $browser->get('/run')->body;
                self::assertStringContainsString(sprintf('%s, fight %d of %d, round 1', $name, $number + 1, BossRun::FIGHTS), $page);
                if (!$run->isBoss($number)) {
                    self::assertStringContainsString(self::FIGHT_IT_OUT_ON, $page, sprintf('%s, guard %d', $runId, $number + 1));
                    $guardPage = $page;
                    continue;
                }

                self::assertStringContainsString(self::FIGHT_IT_OUT_OFF, $page, $runId);
                $before = $this->current();
                $state = $this->state();
                $this->assertRedirect('/run', $browser->post('/run/move', self::fields($page, 'serial', 'round') + ['move' => 'fight-it-out']));
                self::assertStringContainsString('That move can&#039;t be played now.', $browser->get('/run')->body);
                $this->assertRedirect('/run', $browser->post('/run/move', self::fields($guardPage, 'serial', 'round') + ['move' => 'fight-it-out']));
                self::assertStringContainsString('That was already done. Here is where the run stands.', $browser->get('/run')->body);
                $after = $this->current();
                self::assertSame([$before->serial, $before->fight?->toJson()], [$after->serial, $after->fight?->toJson()], 'Nothing changed.');
                self::assertSame([$state->health, $state->supplies, $state->xp], [$this->state()->health, $this->state()->supplies, $this->state()->xp]);
            }
        }
        self::assertSame(0, $this->dice->left(), 'Nothing rolled but each fight\'s seed.');
    }

    public function testALossShowsTheRunsLossLineAndTheNextTryStartsFromTheFirstCard(): void
    {
        $browser = $this->atBakalar();
        $town = $browser->get('/town')->body;
        $browser->post('/run/start', self::fields($town, 'run', 'serial'));
        $this->toFight($browser);

        $run = $this->current();
        $fight = $run->fight;
        self::assertNotNull($fight);
        $state = $this->state();
        $hit = CombatRules::fromBalance($this->balance())->damage($fight->enemy->attack, $state->stats->defense, 125, -$state->stats->damageTakenPercent);
        for ($health = $state->health; $health > 0; $health -= $hit) {
            $this->dice->then(100, 1, 125);
        }
        $page = $browser->get('/run')->body;
        $this->assertRedirect('/run', $browser->post('/run/move', self::fields($page, 'serial', 'round') + ['move' => 'fight-it-out']));

        $lost = $browser->get('/run')->body;
        self::assertStringContainsString('<title>You lost | Free Country</title>', $lost);
        self::assertMatchesRegularExpression('/Placeholder loss line (one|two)\./', $lost);
        self::assertStringContainsString('The run is over. The next try starts from the first card.', $lost);
        self::assertStringContainsString('-50', $lost, 'The supplies carried.');
        self::assertSame([0, 0, true], [$this->state()->health, $this->state()->supplies, $this->state()->outUntilReset]);
        $town = $browser->get('/town')->body;
        self::assertStringContainsString('<span>Bakalar</span><span class="btn__note">Out until the new day</span>', $town);

        // The next day the next try starts from the first card.
        $this->advance(86400);
        $town = $browser->get('/town')->body;
        $this->assertRedirect('/run', $browser->post('/run/start', self::fields($town, 'run', 'serial')));
        self::assertStringContainsString('Placeholder paragraph for bakalar card 1.', $browser->get('/run')->body);
        self::assertSame(0, $this->dice->left());
    }

    public function testAFullPackShowsTheBossGearPanelAndTheWinWaitsForRoom(): void
    {
        $browser = $this->atBakalar();
        foreach (range(1, 10) as $item) {
            $this->db->execute('INSERT INTO player_gear (player_id, item_id, worn, created_at) VALUES (?, ?, NULL, ?)', [$this->playerId(), 'makarov-pm', '2026-12-03 15:00:00']);
        }
        $this->dice->then(self::SEED);
        $this->runs()->startAt($this->playerId(), 'bakalar', 6, $this->now);
        $this->winFight($browser);

        $result = $browser->get('/run')->body;
        foreach (['Boss gear', 'Sample gear (bakalar-weapon)', '<span>Pack it</span><span class="btn__note">Pack is full</span>', '<span>Wear it</span><span class="btn__note">Pack is full</span>'] as $text) {
            self::assertStringContainsString($text, $result);
        }
        self::assertStringNotContainsString('href="/run/won', $result, 'The win waits for the gear.');
        self::assertStringContainsString('<span>Bakalar</span><span class="btn__note">Boss gear waiting</span>', $browser->get('/town')->body);
        $this->assertRedirect('/patrol', $browser->post('/patrol', ['risk' => 'patrol', 'patrol' => '0']));
        self::assertStringContainsString('Wear or pack the boss gear first.', $browser->get('/patrol')->body);

        // Leave one item, then pack it.
        $row = $this->db->fetchValue('SELECT id FROM player_gear WHERE player_id = ? AND worn IS NULL ORDER BY id LIMIT 1', [$this->playerId()]);
        self::assertIsInt($row);
        $leave = $browser->get('/gear/leave?item=' . $row)->body;
        $browser->post('/gear/leave', self::fields($leave, 'item', 'id'));
        $result = $browser->get('/run')->body;
        $this->assertRedirect('/run', $browser->post('/run/gear', self::fields($result, 'serial', 'worn') + ['take' => 'pack']));
        $packed = $browser->get('/run')->body;
        self::assertStringContainsString('Into your pack: Sample gear (bakalar-weapon).', $packed);
        self::assertStringContainsString('href="/run/won?run=bakalar&amp;card=1"', $packed);
        self::assertFalse($this->state()->bossGearWaiting);

        // It stays: no Leave on the gear screen, and Dutch won't buy it.
        $gear = $browser->get('/gear')->body;
        self::assertStringContainsString('Sample gear (bakalar-weapon)', $gear);
        self::assertStringContainsString('Boss gear stays', $gear);
        $shop = $browser->get('/shop')->body;
        self::assertStringContainsString('Not for sale', $shop);
    }

    public function testTheCityHallWinLeadsIntoTheClosingCardAndFreesColumbusForThatPlayerOnly(): void
    {
        $other = $this->loggedIn(StoryStart::Done, email: 'bo@example.com', name: 'Bo');
        $browser = $this->loggedIn(StoryStart::Done);
        $this->states()->setLevel($this->playerId(), 10, $this->now);
        $town = $browser->get('/town')->body;
        self::assertStringContainsString('<input type="hidden" name="run" value="city-hall">', $town);
        self::assertStringContainsString('scene-town-after-bakalar', $town);

        $this->dice->then(self::SEED);
        $this->runs()->startAt($this->playerId(), 'city-hall', 6, $this->now);
        $this->winFight($browser);
        $result = $browser->get('/run')->body;
        self::assertStringContainsString('Sample gear (city-hall-armor)', $result);
        $freed = array_values(array_filter($this->eventPosts($this->playerId()), static fn (array $post): bool => $post[0] !== 'level-up'));
        self::assertSame([['columbus-freed', null]], $freed, 'One post for the win and Columbus freed.');
        self::assertStringContainsString('href="/run/won?run=city-hall&amp;card=1"', $result);

        $last = $browser->get('/run/won?run=city-hall&card=2')->body;
        self::assertStringContainsString('Placeholder paragraph for city-hall-won card 2.', $last);
        self::assertStringContainsString('href="/run/closing"', $last, 'The win leads into the closing card.');
        $closing = $browser->get('/run/closing')->body;
        self::assertStringContainsString('Placeholder paragraph for closing card 1.', $closing);
        self::assertStringContainsString('Placeholder label.', $closing);

        // The freed town: its lines, the freed standing orders, no current order, the art and the label.
        $town = $browser->get('/town')->body;
        self::assertStringContainsString('Around town', $town);
        self::assertMatchesRegularExpression('/Placeholder freed town line \d\./', $town);
        self::assertMatchesRegularExpression('/Placeholder freed standing order \d\./', $town);
        self::assertStringNotContainsString('Placeholder order after the first run.', $town);
        self::assertStringNotContainsString('Current order', $town);
        self::assertStringContainsString('scene-town-freed', $town);
        self::assertStringContainsString('<span>Placeholder label.</span><span class="btn__note">Soon</span>', $town);
        self::assertStringNotContainsString('name="run" value=', $town, 'No boss button.');

        // Only for the player who won it.
        $theirs = $other->get('/town')->body;
        self::assertStringNotContainsString('Around town', $theirs);
        self::assertStringContainsString('Placeholder order after the first run.', $theirs);
        self::assertSame(302, $other->get('/run/closing')->status);

        // On patrol, every fight is a holdout, with the holdouts' contact line.
        $this->dice->then(100, 23, 1, 0, self::SEED);
        $this->assertRedirect('/patrol', $browser->post('/patrol', ['risk' => 'patrol', 'patrol' => '0']));
        self::assertMatchesRegularExpression('/(The sample enemy \(motor-rifleman\) is a placeholder holdout\.|Placeholder holdout line for the sample enemy \(motor-rifleman\)\.)/', $browser->get('/patrol')->body);
        self::assertSame(0, $this->dice->left());
    }

    public function testHarlansCornerReplaysTheWinsAndTheClosingCardForFree(): void
    {
        $browser = $this->atBakalar();
        $this->assertRedirect('/town', $browser->get('/run/won?run=bakalar&card=1'), 'Not beaten yet.');
        $this->assertRedirect('/town', $browser->get('/run/closing'));
        $this->assertRedirect('/town', $browser->get('/run'), 'No run yet.');
        self::assertStringNotContainsString('Replay the win.', $browser->get('/safehouse')->body);

        $this->runs()->free($this->playerId(), true, $this->now);
        $supplies = $this->state()->supplies;
        $safehouse = $browser->get('/safehouse')->body;
        foreach ([
            'href="/run/won?run=bakalar&amp;card=1"',
            'href="/run/won?run=city-hall&amp;card=1"',
            'href="/run/closing"',
            'Replay the win.',
            'Replay the closing card.',
        ] as $text) {
            self::assertStringContainsString($text, $safehouse);
        }
        foreach (['/run/won?run=bakalar&card=1', '/run/won?run=bakalar&card=2', '/run/won?run=city-hall&card=1', '/run/closing'] as $path) {
            self::assertSame(200, $browser->get($path)->status, $path);
        }
        self::assertSame($supplies, $this->state()->supplies, 'A replay pays nothing.');
        self::assertSame([], $this->eventPosts($this->playerId()), 'And posts nothing.');
        $this->assertRedirect('/town', $browser->get('/run/won?run=nowhere&card=1'));
    }

    public function testTheRunDevToolsWorkAndEveryUseIsLogged(): void
    {
        $browser = $this->loggedIn(StoryStart::Night, admin: true);
        $this->states()->setLevel($this->playerId(), 8, $this->now);
        $this->stories()->setStep($this->playerId(), 4, 4, $this->now);
        $tools = $browser->get('/dev/tools')->body;
        foreach (['Your boss runs', 'value="bakalar:6"', 'Bakalar, step 7: the boss, bakalar-boss', 'Bakalar, open'] as $text) {
            self::assertStringContainsString($text, $tools);
        }

        $this->dice->then(self::SEED);
        foreach ([
            [['tool' => 'run-start', 'value' => 'bakalar:6'], 'Bakalar started at step 7 of 7: the boss, bakalar-boss. No patrol was used'],
            [['tool' => 'run-signature'], 'The boss&#039;s next turn is its signature move.'],
            [['tool' => 'run-start', 'value' => 'bakalar:9'], 'Run bakalar has steps 0 to 6.'],
            [['tool' => 'run-start', 'value' => 'x'], 'Pick a run and a step.'],
            [['tool' => 'boss-on', 'value' => 'bakalar'], 'Bakalar is beaten, with nothing paid.'],
            [['tool' => 'boss-off', 'value' => 'bakalar'], 'Bakalar is not beaten, and no boss after it is either.'],
            [['tool' => 'free-on'], 'Columbus is free'],
            [['tool' => 'free-off'], 'Columbus is taken back'],
            [['tool' => 'boss-reset'], 'The bosses are reset'],
        ] as [$fields, $message]) {
            $this->assertRedirect('/dev/tools', $browser->post('/dev/tools', $fields));
            self::assertStringContainsString($message, $browser->get('/dev/tools')->body, $fields['tool']);
        }

        $story = $this->stories()->current($this->playerId());
        self::assertSame([false, false], [$story->bakalarBeaten, $story->cityHallBeaten]);
        self::assertSame(15, $this->state()->patrolsLeft, 'No patrol used.');
        self::assertSame(9, substr_count($this->log(), 'Dev tool used'), 'Every use is logged.');
        self::assertSame([], $this->eventPosts($this->playerId()), 'The dev tools post nothing.');
        self::assertSame(0, $this->dice->left());
    }

    public function testTheRunDevToolsDoNotExistInProduction(): void
    {
        $browser = $this->loggedIn(StoryStart::Night, admin: true, environment: 'production');

        foreach (['run-start', 'run-signature', 'boss-on', 'boss-off', 'free-on', 'free-off', 'boss-reset'] as $tool) {
            self::assertSame(404, $browser->post('/dev/tools', ['tool' => $tool, 'value' => 'bakalar:0'])->status, $tool);
        }
        self::assertNull($this->runs()->current($this->playerId()));
        self::assertFalse($this->stories()->current($this->playerId())->bakalarBeaten);
        self::assertStringNotContainsString('Dev tool used', $this->log());
    }

    // Helpers -------------------------------------------------------------------------------------

    /**
     * A logged-in player at level 8 with the last briefing had: Bakalar is open.
     */
    private function atBakalar(): Browser
    {
        $browser = $this->loggedIn(StoryStart::Night);
        $this->states()->setLevel($this->playerId(), 8, $this->now);
        $this->stories()->setStep($this->playerId(), 4, 4, $this->now);

        return $browser;
    }

    /**
     * Next through the run's screens to its next fight, which starts: its seed is its only roll.
     */
    private function toFight(Browser $browser): void
    {
        for ($guard = 0; $guard < 10; $guard++) {
            $run = $this->current();
            if ($run->fight !== null && $run->fight->isOpen()) {
                return;
            }
            $boss = $this->bossRun();
            if ($boss->fightAt($run->step + 1) !== null) {
                $this->dice->then(self::SEED);
            }
            $page = $browser->get('/run')->body;
            $this->assertRedirect('/run', $browser->post('/run/next', self::fields($page, 'serial', 'step')), 'A card or a fight, each opens at its top.');
        }
        self::fail('No fight came.');
    }

    /**
     * Win the open fight through its screen: every shot hits at the top swing, and every answer
     * misses. A guard falls to one Fight it out, and the boss to one Attack a round, since Fight it
     * out is off against a boss (decision 67). The warned-strike boss doesn't warn. The extra-guard
     * boss calls its guard under the line, with no roll. The boss's fall rolls once more for each
     * event post it makes on the net, to pick its line: a level-up's when the win crosses a mark,
     * then the win's.
     */
    private function winFight(Browser $browser): void
    {
        $fight = $this->current()->fight;
        self::assertNotNull($fight);
        $stats = $this->state()->stats;
        $damage = CombatRules::fromBalance($this->balance())->damage($stats->attack, $fight->enemy->defense, 125, $stats->damagePercent);
        $health = $fight->enemyHealth;
        $called = $fight->boss->guardCalled ?? false;
        $rounds = 0;
        while (true) {
            $rounds++;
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
        if ($fight->boss !== null) {
            $state = $this->state();
            $xp = min(PlayerStates::MAX_XP, $state->xp + $this->bossRules()->boss($this->bossRun())->xp);
            if ($this->states()->rules()->levels()->level($xp) > $state->level) {
                $this->dice->then(self::POST_PICK);
            }
            $this->dice->then(self::POST_PICK);
        }

        if ($fight->boss === null) {
            $page = $browser->get('/run')->body;
            $this->assertRedirect('/run', $browser->post('/run/move', self::fields($page, 'serial', 'round') + ['move' => 'fight-it-out']));
        } else {
            for ($round = 1; $round <= $rounds; $round++) {
                $page = $browser->get('/run')->body;
                $this->assertRedirect($round < $rounds ? '/run#last-round' : '/run', $browser->post('/run/move', self::fields($page, 'serial', 'round') + ['move' => 'attack']));
            }
        }
        self::assertSame(0, $this->dice->left(), 'Every roll used.');
    }

    /**
     * The hidden fields a page's first form with them carries.
     *
     * @return array<string, string>
     */
    private static function fields(string $html, string ...$names): array
    {
        $fields = [];
        foreach ($names as $name) {
            self::assertSame(1, preg_match('#<input type="hidden" name="' . $name . '" value="([^"]*)">#', $html, $match), 'No field ' . $name);
            $fields[$name] = $match[1];
        }

        return $fields;
    }

    private function loggedIn(
        StoryStart $story,
        bool $admin = false,
        string $environment = 'development',
        string $email = 'ash@example.com',
        string $name = 'Ash',
    ): Browser {
        $this->makePlayer(email: $email, name: $name, background: Background::Mechanic, story: $story);
        if ($admin) {
            self::assertTrue($this->players()->setAdmin($email, true));
        }

        $root = (string) realpath(self::ROOT);
        $config = (new ConfigLoader($root))->fromArray([
            'app' => ['env' => $environment, 'url' => 'https://dev.example.test', 'test_error_button' => false],
            'db' => self::settings(),
            'session' => ['secure' => true],
            'log' => ['path' => $this->logger->path()],
            'mail' => ['transport' => $environment === 'production' ? 'smtp' : 'log', 'smtp' => ['host' => 'smtp.example.test', 'port' => 465, 'user' => 'unused', 'password' => 'unused']],
            'content' => ['path' => ''],
        ]);

        $browser = new Browser(fn (ArraySessionStore $session): App => new App(
            $root,
            $config,
            $this->logger,
            $session,
            $this->clock,
            FakeHttpClient::clean(),
            null,
            $this->dice,
        ));
        $this->assertRedirect('/town', $browser->post('/login', ['email' => $email, 'password' => self::PASSWORD]));

        return $browser;
    }

    private function current(): PlayerRun
    {
        $run = $this->runs()->current($this->playerId());
        self::assertNotNull($run);

        return $run;
    }

    private function bossRun(): BossRun
    {
        return $this->runs()->run($this->current()->runId) ?? self::fail('No such run.');
    }

    /**
     * The run service, for reading where a run stands and for the dev tools' shortcuts. It rolls
     * with the test's dice, as the app does.
     */
    private function runs(): BossRuns
    {
        $balance = $this->balance();
        $catalog = Catalog::load(self::ROOT . '/config');
        $states = $this->states();
        $combat = new Combat(CombatRules::fromBalance($balance), $this->dice);
        $patrols = new Patrols($this->db, $states, $catalog, PatrolRules::fromBalance($balance), $combat, $this->dice, $this->logger, $this->stories($balance), $this->boards($states, $balance), $this->bossRules()->holdouts);

        return new BossRuns($this->db, $states, $patrols, $this->stories($balance), $this->boards($states, $balance), $this->bossRules(), $catalog, $combat, $this->logger);
    }

    private function bossRules(): BossRules
    {
        return BossRules::fromBalance($this->balance(), Catalog::load(self::ROOT . '/config')->story());
    }

    private function states(): PlayerStates
    {
        return new PlayerStates($this->db, $this->clock, $this->balance(), Catalog::load(self::ROOT . '/config'));
    }

    private function state(): PlayerState
    {
        return $this->states()->current($this->playerId(), $this->now);
    }

    private function balance(): Balance
    {
        return Balance::load(self::ROOT . '/config/balance.php');
    }

    private function playerId(): int
    {
        $player = $this->players()->findByEmail('ash@example.com');
        self::assertNotNull($player);

        return $player->id;
    }

    private function log(): string
    {
        return is_file($this->logger->path()) ? (string) file_get_contents($this->logger->path()) : '';
    }

    private function assertRedirect(string $location, Response $response, string $message = ''): void
    {
        self::assertContains($response->status, [302, 303], $message . ' ' . $response->body);
        self::assertSame($location, $response->header('Location'), $message);
    }
}
