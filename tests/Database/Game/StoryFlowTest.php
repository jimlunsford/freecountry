<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Game;

use FreeCountry\Account\Background;
use FreeCountry\App;
use FreeCountry\Balance\Balance;
use FreeCountry\Config\ConfigLoader;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Http\Response;
use FreeCountry\Tests\Support\AccountTestCase;
use FreeCountry\Tests\Support\ArraySessionStore;
use FreeCountry\Tests\Support\Browser;
use FreeCountry\Tests\Support\FakeHttpClient;
use FreeCountry\Tests\Support\ScriptedDice;
use FreeCountry\Tests\Support\StoryStart;

/**
 * The story screens, through whole requests, with the sample content and scripted dice: invasion
 * night before the town, Harlan's briefings, his corner in the safehouse, the intel on a story
 * event's result, and the story's dev tools. The test clock starts at 1000 EST on Dec 3, 2026.
 */
final class StoryFlowTest extends AccountTestCase
{
    private const SEED = 4242;

    /** The game screens behind invasion night, by GET. */
    private const GATED = ['/town', '/patrol', '/patrol/result', '/gear', '/gear/swap', '/gear/leave', '/aid-station', '/shop', '/safehouse', '/briefing?number=1&card=1'];

    private ScriptedDice $dice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dice = new ScriptedDice();
    }

    public function testANewPlayerIsSentToInvasionNightFromEveryGameScreen(): void
    {
        $browser = $this->loggedIn(StoryStart::None);

        foreach (self::GATED as $path) {
            $this->assertRedirect('/invasion-night', $browser->get($path), $path);
        }
        $post = $browser->post('/patrol', ['risk' => 'patrol', 'patrol' => '0']);
        self::assertSame(303, $post->status);
        self::assertSame('/invasion-night', $post->header('Location'));
        self::assertSame(15, $this->state()->patrolsLeft, 'Nothing happened.');

        $page = $browser->get('/invasion-night');
        self::assertSame(200, $page->status);
        foreach ([
            '<title>Invasion night | Free Country</title>',
            '1 of 7',
            'Placeholder paragraph for invasion-night card 1.',
            'Placeholder line for the nurse background.',
            'action="/invasion-night"',
            '<input type="hidden" name="step" value="0">',
            '<span>Next</span>',
        ] as $expected) {
            self::assertStringContainsString($expected, $page->body);
        }
        self::assertStringNotContainsString('Placeholder line for the mechanic background.', $page->body, 'Only the player\'s own background line.');
    }

    public function testInvasionNightPlaysThroughTheGuidedFightToTheTownAndPaysNothing(): void
    {
        $browser = $this->loggedIn(StoryStart::None);

        foreach ([1, 2, 3] as $card) {
            $page = $browser->get('/invasion-night')->body;
            self::assertStringContainsString(sprintf('Placeholder paragraph for invasion-night card %d.', $card), $page);
            $this->assertRedirect('/invasion-night', $browser->post('/invasion-night', self::fields($page, 'story', 'step')));
        }

        // The guided fight, on the fight screen: each step's line, and only its move is live.
        foreach (['attack', 'take_cover', 'bandage', 'aim', 'finish'] as $round => $step) {
            $fight = $browser->get('/invasion-night')->body;
            self::assertStringContainsString(sprintf('Placeholder guided fight line (%s).', $step), $fight);
            self::assertStringContainsString('Placeholder guided fight line (contact).', $fight);
            self::assertStringContainsString('action="/invasion-night/move"', $fight);
            self::assertStringContainsString(sprintf('<input type="hidden" name="round" value="%d">', $round), $fight);
            $asked = $step === 'finish' ? 'attack' : str_replace('_', '-', $step);
            self::assertMatchesRegularExpression(sprintf('#name="move" value="%s">#', $asked), $fight, 'The move it asks for is live.');
            self::assertSame(5, preg_match_all('#name="move" value="[a-z-]+" disabled>#', $fight), 'The other five wait.');
            self::assertStringContainsString('Not tonight', $fight, 'Fall back and Fight it out are off.');
            self::assertLandingSpot($fight);
            $this->assertRedirect('/invasion-night#last-round', $browser->post('/invasion-night/move', self::fields($fight, 'story', 'round') + ['move' => $asked]));
        }
        $won = $browser->get('/invasion-night')->body;
        self::assertStringContainsString('Placeholder guided fight line (win).', $won);
        self::assertStringNotContainsString('name="move"', $won, 'No moves left.');
        self::assertLandingSpot($won);
        $this->assertRedirect('/invasion-night', $browser->post('/invasion-night', self::fields($won, 'story', 'step')));

        foreach ([4, 5, 6] as $card) {
            $page = $browser->get('/invasion-night')->body;
            self::assertStringContainsString(sprintf('Placeholder paragraph for invasion-night card %d.', $card), $page);
            self::assertStringContainsString($card === 6 ? '<span>Report in</span>' : '<span>Next</span>', $page);
            $this->assertRedirect($card === 6 ? '/town' : '/invasion-night', $browser->post('/invasion-night', self::fields($page, 'story', 'step')));
        }

        self::assertSame(200, $browser->get('/town')->status);
        $this->assertRedirect('/town', $browser->get('/invasion-night'), 'It plays once.');
        $state = $this->state();
        self::assertSame([0, 1, 50, 15, 100], [$state->xp, $state->level, $state->supplies, $state->patrolsLeft, $state->health], 'No XP, no supplies, no patrol, full health.');
        self::assertNull($this->patrol(), 'No fight won and no drop.');
        self::assertSame([], $this->dice->asked, 'Nothing is rolled.');
        self::assertSame(0, $this->rows('net_posts'), 'Nothing posts on the net.');
    }

    public function testAReloadShowsTheSameStepAndAResentFormChangesNothing(): void
    {
        $browser = $this->loggedIn(StoryStart::None);
        $first = $browser->get('/invasion-night')->body;

        $this->assertRedirect('/invasion-night', $browser->post('/invasion-night', self::fields($first, 'story', 'step')));
        $this->assertRedirect('/invasion-night', $browser->post('/invasion-night', self::fields($first, 'story', 'step')));
        $second = $browser->get('/invasion-night')->body;
        self::assertStringContainsString('That was already done. Here is where the night stands.', $second);
        self::assertStringContainsString('2 of 7', $second);
        self::assertSame(self::withoutToken($browser->get('/invasion-night')->body), self::withoutToken($browser->get('/invasion-night')->body), 'A reload shows the same card.');

        foreach ([2, 3] as $card) {
            $page = $browser->get('/invasion-night')->body;
            $browser->post('/invasion-night', self::fields($page, 'story', 'step'));
        }
        $fight = $browser->get('/invasion-night')->body;
        $this->assertRedirect('/invasion-night', $browser->post('/invasion-night/move', self::fields($fight, 'story', 'round') + ['move' => 'aim']));
        self::assertStringContainsString('Not yet. Play the move he asks for.', $browser->get('/invasion-night')->body);

        $browser->post('/invasion-night/move', self::fields($fight, 'story', 'round') + ['move' => 'attack']);
        $this->assertRedirect('/invasion-night', $browser->post('/invasion-night/move', self::fields($fight, 'story', 'round') + ['move' => 'attack']));
        $again = $browser->get('/invasion-night')->body;
        self::assertStringContainsString('That was already done. Here is where the night stands.', $again);
        self::assertStringContainsString('<input type="hidden" name="round" value="1">', $again, 'One move played.');
    }

    public function testExistingPlayersStartAtInvasionNightAndThenAtSetOne(): void
    {
        // A player from before the story: no story row, level 5.
        $browser = $this->loggedIn(StoryStart::None);
        $this->states()->setLevel($this->playerId(), 5, $this->now);
        $this->assertRedirect('/invasion-night', $browser->get('/town'));

        $this->playNight($browser);

        $story = $this->stories()->current($this->playerId());
        $rules = $this->stories()->rules();
        self::assertSame(1, $rules->openSet($story));
        self::assertNull($rules->dueBriefing($story, 5), 'The first briefing waits for set 1.');
        self::assertTrue($rules->chance($story, 5)->certain(), 'And every patrol is a story event until it is found.');
        $town = $browser->get('/town')->body;
        self::assertStringNotContainsString('Harlan wants to see you.', $town);
    }

    public function testHarlanCallsThePlayerInAndTheBriefingPaysItsDropOnce(): void
    {
        $browser = $this->loggedIn(StoryStart::Night);
        $this->states()->setLevel($this->playerId(), 2, $this->now);
        $this->stories()->setStep($this->playerId(), 0, 1, $this->now);

        $town = $browser->get('/town')->body;
        self::assertStringContainsString('<span>Harlan wants to see you.</span>', $town);
        self::assertStringContainsString('action="/briefing"', $town);
        self::assertStringContainsString('<input type="hidden" name="briefing" value="1">', $town);
        self::assertStringContainsString('<span>Patrol</span><span class="btn__note">Harlan wants to see you</span>', $town, 'The patrol button says why it waits.');

        $pick = $browser->get('/patrol')->body;
        self::assertStringContainsString('Harlan wants to see you before you head out again.', $pick);
        self::assertStringContainsString('action="/briefing"', $pick);
        $this->assertRedirect('/patrol', $browser->post('/patrol', ['risk' => 'patrol', 'patrol' => '0']));
        self::assertSame(15, $this->state()->patrolsLeft, 'A patrol waits for the briefing.');

        $this->assertRedirect('/briefing?number=1&card=1', $browser->post('/briefing', self::fields($town, 'story', 'briefing')));
        $card = $browser->get('/briefing?number=1&card=1')->body;
        foreach ([
            '<title>Briefing 1 | Free Country</title>',
            '1 of 3',
            'Harlan&#039;s supply drop: +25 supplies, carried.',
            'Placeholder paragraph for briefing-1 card 1.',
            'href="/briefing?number=1&amp;card=2"',
            'href="/briefing?number=1&amp;card=3"',
            '<span>Skip</span>',
        ] as $expected) {
            self::assertStringContainsString($expected, $card);
        }
        self::assertSame([75, 1], [$this->state()->supplies, $this->stories()->current($this->playerId())->briefingsHad], 'Paid on opening, into carried supplies.');

        // Skip to the last card: the order and the drop.
        $last = $browser->get('/briefing?number=1&card=3')->body;
        foreach (['3 of 3', 'New order', 'Placeholder order from briefing 1.', '+25 supplies', 'href="/safehouse#harlan"'] as $expected) {
            self::assertStringContainsString($expected, $last);
        }

        // The same form again pays nothing.
        $this->assertRedirect('/town', $browser->post('/briefing', self::fields($town, 'story', 'briefing')));
        $town = $browser->get('/town')->body;
        self::assertStringContainsString('That briefing isn&#039;t waiting for you. Here is where things stand.', $town);
        self::assertSame(75, $this->state()->supplies);

        // The new order is the current order, above the standing order line.
        self::assertStringContainsString('Current order', $town);
        self::assertStringContainsString('Placeholder order from briefing 1.', $town);
        self::assertStringNotContainsString('<span>Harlan wants to see you.</span>', $town);
        self::assertStringContainsString('<input type="hidden" name="risk" value="patrol">', $browser->get('/patrol')->body, 'The patrol can go.');
    }

    public function testTheLevelEightBriefingShowsTheBackgroundLineAndOpensBakalar(): void
    {
        $browser = $this->loggedIn(StoryStart::Night, background: Background::Farmer);
        $this->states()->setLevel($this->playerId(), 8, $this->now);
        $this->stories()->setStep($this->playerId(), 3, 4, $this->now);
        $town = $browser->get('/town')->body;
        self::assertStringContainsString('<input type="hidden" name="briefing" value="4">', $town);

        $this->assertRedirect('/briefing?number=4&card=1', $browser->post('/briefing', self::fields($town, 'story', 'briefing')));
        $card = $browser->get('/briefing?number=4&card=3')->body;
        self::assertStringContainsString('Placeholder line for the farmer background.', $card);
        self::assertStringNotContainsString('Placeholder line for the nurse background.', $card);
        self::assertSame(150, $this->state()->supplies);

        $town = $browser->get('/town')->body;
        self::assertStringContainsString('<input type="hidden" name="run" value="bakalar">', $town, 'Bakalar opens.');
        self::assertStringContainsString('<span>Bakalar</span><span class="btn__note">Uses a patrol</span>', $town);
        self::assertStringContainsString('Placeholder order from briefing 4.', $town);
    }

    public function testHarlansCornerReplaysEveryBriefingWithNoSecondDropAndListsTheIntel(): void
    {
        $browser = $this->loggedIn(StoryStart::Night);
        $empty = $browser->get('/safehouse')->body;
        self::assertStringContainsString('<h2 class="label" id="harlan-title">Harlan\'s corner</h2>', $empty);
        self::assertStringContainsString('No briefings yet. Harlan calls you in at level 2.', $empty);
        self::assertStringContainsString('No intel yet. Story events on patrol leave it.', $empty);

        $this->stories()->setStep($this->playerId(), 2, 2, $this->now);
        $safehouse = $browser->get('/safehouse')->body;
        foreach ([1, 2] as $number) {
            self::assertStringContainsString(sprintf('href="/briefing?number=%d&amp;card=1"', $number), $safehouse);
        }
        self::assertStringNotContainsString('href="/briefing?number=3', $safehouse);
        self::assertStringContainsString('Replay. No second drop.', $safehouse);
        $list = [];
        for ($event = 1; $event <= 6; $event++) {
            $list[] = sprintf('      <li>Placeholder intel line from story-%d.</li>', $event);
        }
        self::assertStringContainsString("<ol class=\"intel__list\">\n" . implode("\n", $list) . "\n    </ol>", $safehouse, 'In the order found.');

        self::assertSame(200, $browser->get('/briefing?number=2&card=1')->status);
        self::assertSame(200, $browser->get('/briefing?number=2&card=3')->status);
        self::assertSame(50, $this->state()->supplies, 'A replay pays nothing.');
        $this->assertRedirect('/town', $browser->get('/briefing?number=3&card=1'), 'Not had yet.');
        $this->assertRedirect('/town', $browser->get('/briefing?number=x'));
    }

    public function testEveryStoryEventResultEndsWithItsIntelLine(): void
    {
        $browser = $this->loggedIn(StoryStart::Night);

        // The event roll, the story's share, then story-1, the first of set 1's three.
        $this->dice->then(1, 1, 0);
        $this->assertRedirect('/patrol', $browser->post('/patrol', ['risk' => 'patrol', 'patrol' => '0']));
        $event = $browser->get('/patrol')->body;
        self::assertStringContainsString('Sample story event (story-1)', $event);
        self::assertStringContainsString('Placeholder choice (first)', $event);
        self::assertStringNotContainsString('Placeholder intel line', $event, 'The intel comes with the result.');

        $this->assertRedirect('/patrol/result', $browser->post('/patrol/choice', ['patrol' => '1', 'choice' => 'first']));
        $result = $browser->get('/patrol/result')->body;
        self::assertStringContainsString('<h2 class="label" id="intel-title">Intel</h2>', $result);
        self::assertStringContainsString('Placeholder intel line from story-1.', $result);

        // story-3's first choice is a fight: its result ends with the intel too.
        $this->dice->then(1, 1, 1, self::SEED);
        $browser->post('/patrol', ['risk' => 'patrol', 'patrol' => '1']);
        $this->assertRedirect('/patrol', $browser->post('/patrol/choice', ['patrol' => '2', 'choice' => 'first']));
        self::assertStringContainsString('name="move" value="attack"', $browser->get('/patrol')->body, 'A fight.');
        $this->dice->then(1, 125, 90, 1, 125, 2);
        $browser->post('/patrol/move', ['patrol' => '2', 'round' => '0', 'move' => 'fight-it-out']);
        $won = $browser->get('/patrol/result')->body;
        self::assertStringContainsString('Placeholder intel line from story-3.', $won);
        self::assertSame(0, $this->dice->left());

        // A normal event's result has none.
        $this->dice->then(1, 76, 0);
        $browser->post('/patrol', ['risk' => 'patrol', 'patrol' => '2']);
        $browser->post('/patrol/choice', ['patrol' => '3', 'choice' => 'move-on']);
        self::assertStringNotContainsString('id="intel-title"', $browser->get('/patrol/result')->body);
    }

    public function testTheResultThatFindsTheSetOffersTheBriefing(): void
    {
        $browser = $this->loggedIn(StoryStart::Night);
        $this->states()->setLevel($this->playerId(), 2, $this->now);

        // At level 2 the briefing waits for set 1, so every patrol is a story event, with no roll for
        // the event chance or the share (decision 59). Each turns up in turn. story-1's and story-3's
        // second choices roll for their sometimes result, and 100 isn't it.
        $result = '';
        foreach ([1 => [100], 2 => [], 3 => [100]] as $serial => $sometimes) {
            $this->dice->then(0, ...$sometimes);
            $this->assertRedirect('/patrol', $browser->post('/patrol', ['risk' => 'patrol', 'patrol' => (string) ($serial - 1)]));
            $this->assertRedirect('/patrol/result', $browser->post('/patrol/choice', ['patrol' => (string) $serial, 'choice' => 'second']));
            $result = $browser->get('/patrol/result')->body;
            self::assertStringContainsString(sprintf('Placeholder intel line from story-%d.', $serial), $result);
            if ($serial < 3) {
                self::assertStringNotContainsString('Before the next patrol', $result);
            }
        }

        self::assertSame(0, $this->dice->left());
        self::assertStringContainsString('<span>Harlan wants to see you.</span><span class="btn__note">Before the next patrol</span>', $result);
        self::assertStringContainsString('<input type="hidden" name="briefing" value="1">', $result);
        self::assertSame(['story-1', 'story-2', 'story-3'], $this->stories()->current($this->playerId())->found);
    }

    public function testTheDevToolsSetTheStoryAndEveryUseIsLogged(): void
    {
        $browser = $this->loggedIn(StoryStart::Night, admin: true);
        $tools = $browser->get('/dev/tools')->body;
        self::assertStringContainsString('Your story', $tools);

        foreach ([
            [['tool' => 'story-step', 'briefings' => '1', 'sets' => '2'], 'Invasion night is done, with 1 of 4 briefings had and 2 of 5 sets found. No drop was paid. No briefing is due.'],
            [['tool' => 'story-step', 'briefings' => '0', 'sets' => '1'], 'with 0 of 4 briefings had and 1 of 5 sets found'],
            [['tool' => 'story-step', 'briefings' => '5', 'sets' => '1'], 'Briefings had must be 0 to 4.'],
            [['tool' => 'story-step', 'briefings' => 'x', 'sets' => '1'], 'Enter whole numbers.'],
            [['tool' => 'story-next-on'], 'On. No set is open now, so it waits'],
            [['tool' => 'story-next-off'], 'Off. Story events turn up at the share, or on every patrol while a step waits for its set.'],
            [['tool' => 'night-replay'], 'Invasion night starts again from its first card.'],
        ] as [$fields, $message]) {
            $this->assertRedirect('/dev/tools', $browser->post('/dev/tools', $fields));
            self::assertStringContainsString($message, $browser->get('/dev/tools')->body, $fields['tool']);
        }

        $story = $this->stories()->current($this->playerId());
        self::assertSame([false, 0, ['story-1', 'story-2', 'story-3']], [$story->nightDone, $story->briefingsHad, $story->found], 'The replay keeps the rest.');
        $this->assertRedirect('/invasion-night', $browser->get('/town'));

        $this->assertRedirect('/dev/tools', $browser->post('/dev/tools', ['tool' => 'story-reset']));
        self::assertStringContainsString('Your story is reset', $browser->get('/dev/tools')->body);
        $story = $this->stories()->current($this->playerId());
        self::assertSame([false, 0, []], [$story->nightDone, $story->briefingsHad, $story->found]);
        self::assertSame(50, $this->state()->supplies, 'No drop was paid.');
        self::assertSame(0, $this->rows('net_posts'), 'Nothing posts on the net.');
        self::assertSame(8, substr_count($this->log(), 'Dev tool used'), 'Every use is logged.');
    }

    public function testTheStoryDevToolsDoNotExistInProduction(): void
    {
        $browser = $this->loggedIn(StoryStart::Night, admin: true, environment: 'production');

        foreach (['story-step', 'story-next-on', 'night-replay', 'story-reset'] as $tool) {
            self::assertSame(404, $browser->post('/dev/tools', ['tool' => $tool, 'briefings' => '4', 'sets' => '5'])->status, $tool);
        }
        $story = $this->stories()->current($this->playerId());
        self::assertSame([true, 0, [], false], [$story->nightDone, $story->briefingsHad, $story->found, $story->bakalarBeaten]);
        self::assertStringNotContainsString('Dev tool used', $this->log());
    }

    /**
     * Play the whole night through the screens.
     */
    private function playNight(Browser $browser): void
    {
        for ($guard = 0; $guard < 20; $guard++) {
            $page = $browser->get('/invasion-night');
            if ($page->status !== 200) {
                $this->assertRedirect('/town', $page);

                return;
            }
            if (preg_match('#name="move" value="([a-z-]+)">#', $page->body, $move) === 1) {
                $browser->post('/invasion-night/move', self::fields($page->body, 'story', 'round') + ['move' => $move[1]]);
            } else {
                $browser->post('/invasion-night', self::fields($page->body, 'story', 'step'));
            }
        }
        self::fail('Invasion night never ended.');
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

    private function loggedIn(StoryStart $story, bool $admin = false, Background $background = Background::Nurse, string $environment = 'development'): Browser
    {
        $this->makePlayer(background: $background, story: $story);
        if ($admin) {
            self::assertTrue($this->players()->setAdmin('ash@example.com', true));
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
        $this->assertRedirect('/town', $browser->post('/login', ['email' => 'ash@example.com', 'password' => self::PASSWORD]));

        return $browser;
    }

    private function states(): PlayerStates
    {
        return new PlayerStates($this->db, $this->clock, Balance::load(self::ROOT . '/config/balance.php'), Catalog::load(self::ROOT . '/config'));
    }

    private function state(): PlayerState
    {
        return $this->states()->current($this->playerId(), $this->now);
    }

    private function patrol(): mixed
    {
        return $this->db->fetchOne('SELECT serial FROM patrols WHERE player_id = ?', [$this->playerId()]);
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

    /**
     * A page with its CSRF fields blanked. Each page masks the token afresh.
     */
    private static function withoutToken(string $html): string
    {
        return (string) preg_replace('/name="_csrf" value="[0-9a-f]+"/', 'name="_csrf" value=""', $html);
    }

    private function assertRedirect(string $location, Response $response, string $message = ''): void
    {
        self::assertContains($response->status, [302, 303], $message . ' ' . $response->body);
        self::assertSame($location, $response->header('Location'), $message);
    }
}
