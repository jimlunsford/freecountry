<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Game;

use FreeCountry\Account\Background;
use FreeCountry\App;
use FreeCountry\Balance\Balance;
use FreeCountry\Config\ConfigLoader;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Patrol\LevelUp;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Http\Response;
use FreeCountry\Tests\Support\AccountTestCase;
use FreeCountry\Tests\Support\ArraySessionStore;
use FreeCountry\Tests\Support\Browser;
use FreeCountry\Tests\Support\FakeHttpClient;
use FreeCountry\Tests\Support\ScriptedDice;
use FreeCountry\View\PatrolText;

/**
 * The patrol screens, through whole requests, with the sample content and scripted dice. The
 * test clock starts at 1000 EST on Dec 3, 2026.
 *
 * Every fight here is with the motor rifleman (health 30), on a Patrol unless a test says not.
 * The player hits 93 percent of the time, for 10 at a swing of 100 and 13 at 125. It hits back
 * 89 percent of the time, for 10 at a swing of 100. Against cover it hits 40 percent of the time,
 * for 4, and the steady shot after cover hits 95 percent of the time, for 11.
 */
final class PatrolFlowTest extends AccountTestCase
{
    private const SEED = 4242;

    /** The rifleman's place in the Patrol role weights: after 22 for scouts. */
    private const RIFLEMAN_ON_PATROL = 23;

    /** A win's last roll, for a drop: 1 in gear.drop_one_in.patrol drops, so 2 doesn't. */
    private const NO_DROP = 2;

    /** A level-up's last roll: the event post's pick, which picks its line on the net. */
    private const POST_PICK = 0;

    private ScriptedDice $dice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dice = new ScriptedDice();
    }

    public function testThePatrolTabOffersThreeRisksInPlainWords(): void
    {
        $page = $this->loggedIn()->get('/patrol');

        self::assertSame(200, $page->status);
        foreach ([
            'Pick your risk',
            '<span>Quiet</span>',
            'Safer. Pays less.',
            '<span>Patrol</span>',
            'Normal risk. Normal pay.',
            '<span>Hunt</span>',
            'Harder. Pays double.',
            '<input type="hidden" name="risk" value="quiet">',
            '<input type="hidden" name="risk" value="hunt">',
            '<input type="hidden" name="patrol" value="0">',
            'href="/patrol" aria-current="page"',
            '15/15',
        ] as $expected) {
            self::assertStringContainsString($expected, $page->body);
        }
    }

    public function testAFightLivesOnTheServerAndAReloadShowsTheSameFight(): void
    {
        $browser = $this->loggedIn();
        $this->startFight($browser);

        $fight = $browser->get('/patrol');
        self::assertSame(200, $fight->status);
        foreach ([
            'Sample enemy (motor-rifleman)',
            'Placeholder card line.',
            'Rifleman',
            'action="/patrol/move"',
            '<input type="hidden" name="patrol" value="1">',
            '<input type="hidden" name="round" value="0">',
            'name="move" value="attack"',
            'name="move" value="fight-it-out"',
            'Health is full',
        ] as $expected) {
            self::assertStringContainsString($expected, $fight->body);
        }
        self::assertSame(14, $this->state()->patrolsLeft);
        self::assertMatchesRegularExpression('#name="move" value="bandage" disabled>#', $fight->body, 'No Bandage at full health.');

        self::assertSame(self::withoutToken($fight->body), self::withoutToken($browser->get('/patrol')->body), 'A reload shows the same fight.');
        self::assertSame(0, $this->dice->left());
    }

    public function testACopWhoMovesFirstSeesTheirLineAndTheEnemyWaitsInRoundOne(): void
    {
        $browser = $this->loggedIn(background: Background::Cop);
        // After the seed, the cop's roll to move first: 1 does.
        $this->startFight($browser, 1);

        $fight = $browser->get('/patrol')->body;
        $contact = strpos($fight, 'Placeholder contact line');
        $cop = strpos($fight, 'Placeholder cop first line.');
        self::assertIsInt($contact);
        self::assertIsInt($cop);
        self::assertLessThan($cop, $contact, "The cop's line follows the contact line.");

        // A hit for 10, and no answer from the rifleman.
        $this->dice->then(1, 100);
        $this->assertRedirect('/patrol#last-round', $browser->post('/patrol/move', ['patrol' => '1', 'round' => '0', 'move' => 'attack']));
        self::assertSame(100, $this->state()->health);
        self::assertSame(0, $this->dice->left());
        self::assertStringContainsString('Placeholder cop first line.', $browser->get('/patrol')->body, 'It stays in the log.');
    }

    /**
     * Every fight opens at its top, so the player sees who it is first. After a move the page lands on
     * the last round, right over the moves, so a player pressing Attack over and over never misses.
     */
    public function testAFightOpensAtItsTopAndEachMoveLandsRightOverTheMoves(): void
    {
        $browser = $this->loggedIn();
        $this->dice->then(100, self::RIFLEMAN_ON_PATROL, 1, 0, self::SEED);
        $this->assertRedirect('/patrol', $browser->post('/patrol', ['risk' => 'patrol', 'patrol' => '0']));
        self::assertLandingSpot($browser->get('/patrol')->body);

        // Attack: a hit for 10, and the rifleman hits back. Then Aim and Take cover, and he misses. A
        // Bandage, and he misses again. Then no getting away, and he hits.
        foreach (['attack' => [1, 100, 1, 100], 'aim' => [100], 'take-cover' => [100], 'bandage' => [100], 'fall-back' => [100, 100]] as $move => $rolls) {
            $this->dice->then(...$rolls);
            $round = $this->round();
            $this->assertRedirect('/patrol#last-round', $browser->post('/patrol/move', ['patrol' => '1', 'round' => (string) $round, 'move' => $move]));
            self::assertSame(0, $this->dice->left(), $move);
            self::assertSame($round + 1, $this->round(), $move);
            self::assertLandingSpot($browser->get('/patrol')->body);
        }

        // The move that ends the fight goes to the result, at its top.
        $this->dice->then(1, 125, 100, 1, 125, self::NO_DROP);
        $this->assertRedirect('/patrol/result', $browser->post('/patrol/move', ['patrol' => '1', 'round' => (string) $this->round(), 'move' => 'fight-it-out']));
        self::assertStringNotContainsString('id="last-round"', $browser->get('/patrol/result')->body, 'Nothing to land on once it is over.');
    }

    public function testAMoveCountsOnceAndAResentFormIsRefused(): void
    {
        $browser = $this->loggedIn();
        $this->startFight($browser);

        // A hit for 10, and the rifleman hits back for 10.
        $this->dice->then(1, 100, 1, 100);
        $this->assertRedirect('/patrol#last-round', $browser->post('/patrol/move', ['patrol' => '1', 'round' => '0', 'move' => 'attack']));
        $fight = $browser->get('/patrol')->body;
        self::assertStringContainsString('<input type="hidden" name="round" value="1">', $fight);
        self::assertStringContainsString('090/100', $fight);
        self::assertStringContainsString('-10 HP', $fight);

        // The same form again, as from a resent page or a second tab.
        $this->assertRedirect('/patrol', $browser->post('/patrol/move', ['patrol' => '1', 'round' => '0', 'move' => 'attack']));
        $again = $browser->get('/patrol')->body;
        self::assertStringContainsString('That move was already played. Here is where the fight stands.', $again);
        self::assertStringContainsString('<input type="hidden" name="round" value="1">', $again);
        self::assertSame(90, $this->state()->health);
        self::assertSame(0, $this->dice->left(), 'Nothing was rolled for the refused form.');
    }

    public function testTakingCoverShowsALighterHitAndASteadyShot(): void
    {
        $browser = $this->loggedIn();
        $this->startFight($browser);
        self::assertStringContainsString('Blocks most of a hit, steadies next attack', $browser->get('/patrol')->body);

        // Under cover the rifleman needs 40 or less, and hits for 4 at a swing of 100, not 10.
        $this->dice->then(1, 100);
        $this->assertRedirect('/patrol#last-round', $browser->post('/patrol/move', ['patrol' => '1', 'round' => '0', 'move' => 'take-cover']));
        $covered = $browser->get('/patrol')->body;
        self::assertSame(96, $this->state()->health);
        foreach (['Placeholder cover line.', 'Placeholder hit in cover line (4).', '-4 HP', 'Steady shot'] as $expected) {
            self::assertStringContainsString($expected, $covered);
        }

        // The steady shot: 94 hits, where a plain one needs 93 or less, for 11 at a swing of 100,
        // not 10. It logs as a hit. Then the rifleman misses.
        $this->dice->then(94, 100, 90);
        $this->assertRedirect('/patrol#last-round', $browser->post('/patrol/move', ['patrol' => '1', 'round' => '1', 'move' => 'attack']));
        $shot = $browser->get('/patrol')->body;
        self::assertStringContainsString('Placeholder hit line (11).', $shot);
        self::assertStringNotContainsString('Steady shot', $shot, 'The bonus is spent.');
        self::assertSame(0, $this->dice->left());
    }

    public function testAWinShowsWhatItPaid(): void
    {
        $browser = $this->loggedIn();
        $this->startFight($browser);

        $this->dice->then(1, 125, 90, 1, 125, 90, 1, 125, self::NO_DROP);
        $this->assertRedirect('/patrol/result', $browser->post('/patrol/move', ['patrol' => '1', 'round' => '0', 'move' => 'fight-it-out']));

        $result = $browser->get('/patrol/result');
        self::assertSame(200, $result->status);
        foreach (['You won', 'Placeholder win headline.', '+15', '+45', 'Contact over', 'Combat log', 'href="/patrol"', '85 XP to level 2.'] as $expected) {
            self::assertStringContainsString($expected, $result->body);
        }
        self::assertStringNotContainsString('class="level-up"', $result->body, 'No mark crossed, no banner.');
        self::assertSame(15, $this->state()->xp);
        self::assertSame(95, $this->state()->supplies);
    }

    public function testAWinThatCrossesAMarkShowsTheLevelUpBanner(): void
    {
        $browser = $this->loggedIn();
        $this->states()->setXp($this->playerId(), 95, $this->now);
        $this->startFight($browser);

        $this->dice->then(1, 125, 90, 1, 125, 90, 1, 125, self::NO_DROP, self::POST_PICK);
        $this->assertRedirect('/patrol/result', $browser->post('/patrol/move', ['patrol' => '1', 'round' => '0', 'move' => 'fight-it-out']));
        self::assertSame(0, $this->dice->left());
        self::assertSame([['level-up', 2]], $this->eventPosts($this->playerId()), 'One event post, with the new level.');

        $result = $browser->get('/patrol/result')->body;
        foreach ([
            '<p class="level-up__tag">Level up</p>',
            '<h2 class="level-up__title" id="level-up-title">Level 2</h2>',
            '<p class="level-up__line">' . e(self::levelUpLine($this->playerId(), new LevelUp(1, 2))) . '</p>',
            '<dt class="haul__what">Health</dt><dd class="readout text-player">+10</dd>',
            '<dt class="haul__what">Attack</dt><dd class="readout">+1</dd>',
            '<dt class="haul__what">Defense</dt><dd class="readout">+1</dd>',
            '290 XP to level 3.',
            'You won',
            '+15',
        ] as $expected) {
            self::assertStringContainsString($expected, $result);
        }
        self::assertSame(1, substr_count($result, 'class="level-up"'));

        $town = $browser->get('/town')->body;
        self::assertStringContainsString('aria-label="Level 2"', $town, 'The town shows the new level.');
        self::assertStringContainsString('010/300 XP', $town, 'And the XP toward level 3: 10 of the 300 between the marks.');
        self::assertStringContainsString('110/110', $town, 'Health rose with full health: the 100 the fight left, and 10.');
    }

    public function testAWinThatCrossesTwoMarksShowsOneBannerWithTheHigherLevel(): void
    {
        // The real balance file, with level 2 at 5 XP and level 3 at 10, so the win's 15 XP crosses both.
        $real = Balance::load(self::ROOT . '/config/balance.php');
        $settings = [];
        foreach (['clock', 'patrol', 'player', 'levels', 'gear', 'backgrounds', 'combat', 'enemies', 'enemy_growth', 'economy', 'events', 'healing', 'story', 'bosses', 'runs', 'signatures', 'holdouts', 'bounties', 'second_wind', 'net'] as $section) {
            $settings[$section] = $real->array($section);
        }
        $settings['levels']['xp'] = array_replace($real->array('levels.xp'), [2 => 5, 3 => 10]);
        $browser = $this->loggedIn(balance: new Balance($settings));
        $this->startFight($browser);

        $this->dice->then(1, 125, 90, 1, 125, 90, 1, 125, self::NO_DROP, self::POST_PICK);
        $this->assertRedirect('/patrol/result', $browser->post('/patrol/move', ['patrol' => '1', 'round' => '0', 'move' => 'fight-it-out']));
        self::assertSame(0, $this->dice->left());
        self::assertSame([['level-up', 3]], $this->eventPosts($this->playerId()), 'Two marks, one event post, with the higher level.');

        $result = $browser->get('/patrol/result')->body;
        self::assertSame(1, substr_count($result, 'class="level-up"'), 'One banner.');
        self::assertSame(1, substr_count($result, 'class="level-up__line"'), 'With one line.');
        foreach ([
            '<h2 class="level-up__title" id="level-up-title">Level 3</h2>',
            '<p class="level-up__line">' . e(self::levelUpLine($this->playerId(), new LevelUp(1, 3))) . '</p>',
            '<dt class="haul__what">Health</dt><dd class="readout text-player">+20</dd>',
            '<dt class="haul__what">Attack</dt><dd class="readout">+2</dd>',
            '<dt class="haul__what">Defense</dt><dd class="readout">+2</dd>',
        ] as $expected) {
            self::assertStringContainsString($expected, $result);
        }
        self::assertStringNotContainsString('Level 2</h2>', $result);
    }

    public function testFallingBackPaysNothing(): void
    {
        $browser = $this->loggedIn();
        $this->startFight($browser);

        $this->dice->then(60);
        $this->assertRedirect('/patrol/result', $browser->post('/patrol/move', ['patrol' => '1', 'round' => '0', 'move' => 'fall-back']));

        $result = $browser->get('/patrol/result')->body;
        foreach (['You fell back', 'Placeholder fell back headline.', 'No XP. The patrol still counts.', '14/15'] as $expected) {
            self::assertStringContainsString($expected, $result);
        }
        self::assertSame(0, $this->state()->xp);
    }

    public function testALossLocksThePlayerOutUntil0400AndOffersTheAidStation(): void
    {
        $browser = $this->loggedIn();
        $this->states()->setHealth($this->playerId(), 8, $this->now);
        $this->startFight($browser);

        // A miss, then the rifleman hits for 10.
        $this->dice->then(94, 1, 100);
        $this->assertRedirect('/patrol/result', $browser->post('/patrol/move', ['patrol' => '1', 'round' => '0', 'move' => 'attack']));

        $result = $browser->get('/patrol/result')->body;
        foreach ([
            'You lost',
            'Placeholder loss headline.',
            'Placeholder line under every loss.',
            '-50',
            '-8',
            '<a class="btn scr__lead btn--primary" href="/aid-station">',
            'Aid station',
        ] as $expected) {
            self::assertStringContainsString($expected, $result);
        }
        self::assertStringNotContainsString('Goes to town for now', $result);

        self::assertStringContainsString('Out until 0400 EST. No patrols until the new day.', $browser->get('/town')->body);
        $pick = $browser->get('/patrol')->body;
        self::assertStringContainsString('Out until the new day', $pick);
        self::assertStringNotContainsString('name="risk"', $pick, 'No risk can be picked.');

        $this->assertRedirect('/patrol', $browser->post('/patrol', ['risk' => 'quiet', 'patrol' => '1']));
        self::assertSame(0, $this->dice->left());
        self::assertSame(14, $this->state()->patrolsLeft);
        self::assertSame(0, $this->state()->supplies);
    }

    public function testAnEventPlaysThroughItsChoice(): void
    {
        $browser = $this->loggedIn();

        // An event, the second in config/events.php: the neighbor, who gives medium supplies.
        $this->dice->then(1, 1);
        $this->assertRedirect('/patrol', $browser->post('/patrol', ['risk' => 'hunt', 'patrol' => '0']));

        $event = $browser->get('/patrol')->body;
        foreach ([
            'Sample event (neighbor)',
            'Placeholder scene for the neighbor event.',
            'action="/patrol/choice"',
            '<input type="hidden" name="choice" value="move-on">',
            'Move on',
        ] as $expected) {
            self::assertStringContainsString($expected, $event);
        }

        $this->assertRedirect('/patrol/result', $browser->post('/patrol/choice', ['patrol' => '1', 'choice' => 'move-on']));
        $result = $browser->get('/patrol/result')->body;
        self::assertStringContainsString('Sample event (neighbor)', $result);
        self::assertStringContainsString('+24', $result, 'Medium is 12, doubled on a Hunt.');

        $this->assertRedirect('/patrol/result', $browser->post('/patrol/choice', ['patrol' => '1', 'choice' => 'move-on']));
        self::assertStringContainsString('That choice was already made. Here is where it stands.', $browser->get('/patrol/result')->body);
        self::assertSame(74, $this->state()->supplies, 'Paid once.');
    }

    public function testTheDevToolsShowThePatrolAndAJumpKeepsAnOpenFightsHealth(): void
    {
        $browser = $this->loggedIn(admin: true);
        $this->startFight($browser);
        $this->dice->then(94, 1, 100);
        $this->assertRedirect('/patrol#last-round', $browser->post('/patrol/move', ['patrol' => '1', 'round' => '0', 'move' => 'attack']));

        $tools = $browser->get('/dev/tools')->body;
        self::assertStringContainsString('Fight open: motor-rifleman, round 2', $tools);
        self::assertStringContainsString('<dt class="label">XP</dt>', $tools);

        $this->assertRedirect('/dev/tools', $browser->post('/dev/tools', ['tool' => 'jump']));
        self::assertStringContainsString('Your fight is still open, so your health stays.', $browser->get('/dev/tools')->body);

        $fight = $browser->get('/patrol')->body;
        self::assertStringContainsString('090/100', $fight);
        self::assertStringContainsString('<input type="hidden" name="round" value="1">', $fight);
        self::assertSame(15, $this->state()->patrolsLeft, 'A new day of patrols.');
    }

    /**
     * Start a Patrol that runs into the motor rifleman: no event, a rifleman, Russia, the first
     * of the pool, and the seed. For a cop, $firstMoveRoll is the roll to move first.
     */
    private function startFight(Browser $browser, ?int $firstMoveRoll = null): void
    {
        $this->dice->then(100, self::RIFLEMAN_ON_PATROL, 1, 0, self::SEED);
        if ($firstMoveRoll !== null) {
            $this->dice->then($firstMoveRoll);
        }
        $this->assertRedirect('/patrol', $browser->post('/patrol', ['risk' => 'patrol', 'patrol' => '0']));
    }

    /**
     * The round the open fight's page is on, from its form.
     */
    private function round(): int
    {
        $fight = $this->db->fetchValue('SELECT fight FROM patrols WHERE player_id = ?', [$this->playerId()]);
        self::assertIsString($fight);
        $stored = json_decode($fight, true);
        self::assertIsArray($stored);
        self::assertIsInt($stored['round'] ?? null);

        return $stored['round'];
    }

    /**
     * A browser logged in as a new player.
     */
    private function loggedIn(bool $admin = false, ?Balance $balance = null, Background $background = Background::Mechanic): Browser
    {
        $this->makePlayer(background: $background);
        if ($admin) {
            self::assertTrue($this->players()->setAdmin('ash@example.com', true));
        }

        $root = (string) realpath(self::ROOT);
        $config = (new ConfigLoader($root))->fromArray([
            'app' => ['env' => 'development', 'url' => 'https://dev.example.test', 'test_error_button' => false],
            'db' => self::settings(),
            'session' => ['secure' => true],
            'log' => ['path' => $this->logger->path()],
            'mail' => ['transport' => 'log', 'smtp' => ['host' => 'smtp.example.test', 'port' => 465, 'user' => 'unused', 'password' => 'unused']],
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
            $balance,
        ));
        $this->assertRedirect('/town', $browser->post('/login', ['email' => 'ash@example.com', 'password' => self::PASSWORD]));

        return $browser;
    }

    /**
     * The sample content's level-up line for this level-up.
     */
    private static function levelUpLine(int $playerId, LevelUp $levelUp): string
    {
        $lines = (new ContentLoader(self::ROOT . '/content-sample'))->dialogueLines(PatrolText::LEVEL_UP, 'banner');

        return $lines[PatrolText::levelUpPick($playerId, $levelUp, count($lines))];
    }

    private function states(): PlayerStates
    {
        return new PlayerStates($this->db, $this->clock, Balance::load(self::ROOT . '/config/balance.php'), Catalog::load(self::ROOT . '/config'));
    }

    private function state(): PlayerState
    {
        return $this->states()->current($this->playerId(), $this->now);
    }

    private function playerId(): int
    {
        $player = $this->players()->findByEmail('ash@example.com');
        self::assertNotNull($player);

        return $player->id;
    }

    /**
     * A page with its CSRF fields blanked. Each page masks the token afresh, so two renders of
     * the same page differ only there.
     */
    private static function withoutToken(string $html): string
    {
        return (string) preg_replace('/name="_csrf" value="[0-9a-f]+"/', 'name="_csrf" value=""', $html);
    }

    private function assertRedirect(string $location, Response $response): void
    {
        self::assertContains($response->status, [302, 303], $response->body);
        self::assertSame($location, $response->header('Location'));
    }
}
