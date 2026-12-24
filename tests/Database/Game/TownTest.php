<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Game;

use FreeCountry\App;
use FreeCountry\Balance\Balance;
use FreeCountry\Config\ConfigLoader;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\DailyLine;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Http\Response;
use FreeCountry\Tests\Support\AccountTestCase;
use FreeCountry\Tests\Support\ArraySessionStore;
use FreeCountry\Tests\Support\Browser;
use FreeCountry\Tests\Support\FakeHttpClient;

/**
 * The town screen and the dev tools, through whole requests. The test clock starts at 1000 EST
 * on Dec 3, 2026: game day 2026-12-03, 18 hours before the next 0400.
 */
final class TownTest extends AccountTestCase
{
    private const SAMPLE = self::ROOT . '/content-sample';

    public function testTheTownShowsThePlayersDay(): void
    {
        $town = $this->loggedIn()->get('/town');

        self::assertSame(200, $town->status);
        foreach ([
            'Ash<span class="sr-only">,</span> <span class="you__background">Mechanic</span>',
            '<h1 class="scr__title">Town</h1>',
            'aria-label="Health"',
            '100/100',
            'aria-label="Patrols left"',
            '15/15',
            'Supplies carried',
            '050',
            'Supplies stashed',
            '000',
            'New day at 0400 EST',
            'data-countdown="64800"',
            '18:00:00',
            '18 hours left',
            'Standing orders',
            'Sample commander',
            'portrait-harlan.svg',
            'Loudspeaker',
            'Sample occupier',
            'portrait-starikov.svg',
            'Patrol',
            'Aid station',
            'Scavenger',
            'Log out',
        ] as $expected) {
            self::assertStringContainsString($expected, $town->body);
        }
        self::assertStringNotContainsString('<span class="btn__note">Soon</span>', $town->body, 'Every way out of town is built.');
        self::assertStringContainsString('href="/shop"', $town->body);
        self::assertStringContainsString('<span class="btn__note">Dutch buys and sells gear</span>', $town->body);
        self::assertStringContainsString('href="/patrol"', $town->body);
        self::assertStringContainsString('href="/aid-station"', $town->body);
        self::assertStringContainsString('<span class="btn__note">Health is full</span>', $town->body);
        self::assertStringContainsString('action="/safehouse/stash-all"', $town->body);
        self::assertStringContainsString('<span class="btn__note">50 supplies into the stash</span>', $town->body);
        self::assertStringContainsString('<span class="btn__note">15 left today</span>', $town->body);
        self::assertStringContainsString(self::order('2026-12-03'), $town->body);
        self::assertStringContainsString(self::loudspeaker('2026-12-03'), $town->body);
        self::assertStringNotContainsString('Out until', $town->body);
        self::assertStringNotContainsString('/dev/tools', $town->body);
    }

    public function testTheLinesAndTheDayChangeAt0400(): void
    {
        $browser = $this->loggedIn();
        $before = $browser->get('/town')->body;

        $this->now = new \DateTimeImmutable('2026-12-04 08:59:59', new \DateTimeZone('UTC'));
        $stillToday = $browser->get('/town')->body;
        self::assertStringContainsString(self::loudspeaker('2026-12-03'), $stillToday);
        self::assertStringContainsString('00:00:01', $stillToday);

        $this->now = new \DateTimeImmutable('2026-12-04 09:00:00', new \DateTimeZone('UTC'));
        $after = $browser->get('/town')->body;

        self::assertNotSame(self::order('2026-12-03'), self::order('2026-12-04'));
        self::assertNotSame(self::loudspeaker('2026-12-03'), self::loudspeaker('2026-12-04'));
        self::assertStringContainsString(self::order('2026-12-03'), $before);
        self::assertStringContainsString(self::order('2026-12-04'), $after);
        self::assertStringContainsString(self::loudspeaker('2026-12-04'), $after);
        self::assertStringContainsString('24:00:00', $after);
    }

    public function testEveryoneHearsTheSameLineOnTheSameDay(): void
    {
        $ash = $this->loggedIn()->get('/town')->body;
        $bea = $this->loggedIn('bea@example.com', 'Bea')->get('/town')->body;

        self::assertStringContainsString(self::loudspeaker('2026-12-03'), $ash);
        self::assertStringContainsString(self::loudspeaker('2026-12-03'), $bea);
    }

    public function testAPlayerOutUntil0400IsTold(): void
    {
        $browser = $this->loggedIn();
        $this->states()->setOutUntilReset($this->id('ash@example.com'), true, $this->now);

        self::assertStringContainsString('Out until 0400 EST. No patrols until the new day.', $browser->get('/town')->body);
    }

    public function testInSummerTheTownSaysEdt(): void
    {
        $this->now = new \DateTimeImmutable('2026-07-01 15:00:00', new \DateTimeZone('UTC'));

        self::assertStringContainsString('New day at 0400 EDT', $this->loggedIn()->get('/town')->body);
    }

    public function testAnAdminInDevelopmentFindsTheDevTools(): void
    {
        $browser = $this->loggedIn(admin: true);

        self::assertStringContainsString('href="/dev/tools"', $browser->get('/town')->body);

        $tools = $browser->get('/dev/tools');
        self::assertSame(200, $tools->status);
        foreach (['Dev tools', 'Development only', 'Jump to 0400', 'Set health', 'Add supplies', 'Set stash', 'Let time pass', 'Set patrols', 'Set level', 'Lock until 0400', '2026-12-03'] as $expected) {
            self::assertStringContainsString($expected, $tools->body);
        }
        self::assertStringNotContainsString('Back to the clock', $tools->body, 'Nothing to undo yet.');
    }

    public function testJumpingTo0400StartsANewDayWithNewLines(): void
    {
        $browser = $this->loggedIn(admin: true);
        $this->assertRedirect('/dev/tools', $browser->post('/dev/tools', ['tool' => 'patrols', 'value' => '3']));
        $this->assertRedirect('/dev/tools', $browser->post('/dev/tools', ['tool' => 'health', 'value' => '40']));
        $spent = $browser->get('/town')->body;
        self::assertStringContainsString('03/15', $spent);
        self::assertStringContainsString('040/100', $spent);

        $this->assertRedirect('/dev/tools', $browser->post('/dev/tools', ['tool' => 'jump']));

        $tools = $browser->get('/dev/tools')->body;
        self::assertStringContainsString('Jumped to 0400. Game day 2026-12-04 started', $tools);
        self::assertStringContainsString('1 day ahead of the clock', $tools);

        $town = $browser->get('/town')->body;
        self::assertStringContainsString(self::order('2026-12-04'), $town);
        self::assertStringContainsString(self::loudspeaker('2026-12-04'), $town);
        self::assertStringContainsString('15/15', $town);
        self::assertStringContainsString('100/100', $town);

        $log = $this->log();
        self::assertStringContainsString('INFO Dev tool used', $log);
        self::assertStringContainsString('"tool":"jump"', $log);
        self::assertStringContainsString('"tool":"patrols","value":"3","result":"done"', $log);
    }

    public function testEveryToolWorks(): void
    {
        $browser = $this->loggedIn(admin: true);

        foreach ([
            [['tool' => 'supplies', 'value' => '25'], 'Added 25 supplies. You carry 75.'],
            // Setting the level changes no gear: the player still wears Dutch's tier 1, +7 and +3.
            [['tool' => 'level', 'value' => '5'], 'Level set to 5, with XP at its mark, 1600. Health is 140/140, Attack 16, Defense 10.'],
            [['tool' => 'xp', 'value' => '1599'], 'XP set to 1599. That is level 4. Health is 130/130, Attack 15, Defense 9.'],
            [['tool' => 'lock'], 'Out until 0400.'],
            [['tool' => 'unlock'], 'The lock is cleared.'],
            [['tool' => 'jump'], 'Jumped to 0400.'],
            [['tool' => 'jump'], 'Game day 2026-12-05 started'],
            [['tool' => 'clock'], 'Back on the clock&#039;s day, 2026-12-03.'],
        ] as [$fields, $message]) {
            $this->assertRedirect('/dev/tools', $browser->post('/dev/tools', $fields));
            self::assertStringContainsString($message, $browser->get('/dev/tools')->body, $fields['tool']);
        }

        $state = $this->states()->current($this->id('ash@example.com'), $this->now);
        self::assertSame(75, $state->supplies);
        self::assertSame(4, $state->level);
        self::assertSame(1599, $state->xp, 'Just under the mark for level 5.');
        self::assertFalse($state->outUntilReset);
        self::assertSame('2026-12-03', $state->gameDay);
        self::assertSame(8, substr_count($this->log(), 'Dev tool used'), 'Every use is logged.');
    }

    public function testTheStashAndTimeToolsWork(): void
    {
        $browser = $this->loggedIn(admin: true);

        foreach ([
            [['tool' => 'stashed', 'value' => '30'], 'Stash set to 30.'],
            [['tool' => 'time', 'value' => '60'], 'Moved your healing clock back 60 minutes. Your health is full.'],
            [['tool' => 'health', 'value' => '40'], 'Health set to 40.'],
            [['tool' => 'time', 'value' => '60'], 'Moved your healing clock back 60 minutes. Health is now 65.'],
            [['tool' => 'lock'], 'Out until 0400.'],
            [['tool' => 'time', 'value' => '60'], 'You are out until 0400, so no health comes back.'],
            [['tool' => 'time', 'value' => '241'], 'Minutes must be 1 to 240.'],
            [['tool' => 'stashed', 'value' => '-1'], 'Stashed supplies must be 0 to 4294967295.'],
        ] as [$fields, $message]) {
            $this->assertRedirect('/dev/tools', $browser->post('/dev/tools', $fields));
            self::assertStringContainsString($message, $browser->get('/dev/tools')->body, $fields['tool']);
        }

        $state = $this->states()->current($this->id('ash@example.com'), $this->now);
        self::assertSame([65, 50, 30], [$state->health, $state->supplies, $state->stashed]);
        self::assertStringContainsString('<dt class="label">Natural healing</dt><dd class="readout">Paused</dd>', $browser->get('/dev/tools')->body);
    }

    public function testBadValuesAreRefusedAndLogged(): void
    {
        $browser = $this->loggedIn(admin: true);

        foreach ([
            [['tool' => 'health', 'value' => 'lots'], 'Enter a whole number.'],
            [['tool' => 'health', 'value' => '500'], 'Health must be 0 to 100.'],
            [['tool' => 'patrols', 'value' => '-1'], 'Patrols left must be 0 to 15.'],
            [['tool' => 'level', 'value' => '99'], 'Level must be 1 to 10.'],
            [['tool' => 'supplies', 'value' => '0'], 'Supplies must be 1 to'],
            [['tool' => 'delete-everyone'], 'Unknown tool.'],
        ] as [$fields, $message]) {
            $this->assertRedirect('/dev/tools', $browser->post('/dev/tools', $fields));
            self::assertStringContainsString($message, $browser->get('/dev/tools')->body);
        }

        self::assertSame(6, substr_count($this->log(), 'Dev tool used'));
        self::assertSame(100, $this->states()->current($this->id('ash@example.com'), $this->now)->health);
    }

    public function testPlayersWhoAreNotAdminsGetA404(): void
    {
        $browser = $this->loggedIn();

        self::assertSame(404, $browser->get('/dev/tools')->status);
        self::assertSame(404, $browser->post('/dev/tools', ['tool' => 'jump'])->status);
        self::assertSame(404, $this->browser('development')->get('/dev/tools')->status, 'Logged out too.');
        self::assertSame(15, $this->states()->current($this->id('ash@example.com'), $this->now)->patrolsLeft);
        self::assertStringNotContainsString('Dev tool used', $this->log());
    }

    public function testTheDevToolsDoNotExistInProduction(): void
    {
        $browser = $this->loggedIn(admin: true, environment: 'production');

        $town = $browser->get('/town');
        self::assertSame(200, $town->status);
        self::assertStringNotContainsString('/dev/tools', $town->body, 'No button.');
        self::assertStringNotContainsString('Dev tools', $town->body);

        self::assertSame(404, $browser->get('/dev/tools')->status, 'No route.');
        self::assertSame(404, $browser->post('/dev/tools', ['tool' => 'jump'])->status, 'No route, even with a good token.');
        self::assertSame('2026-12-03', $this->states()->current($this->id('ash@example.com'), $this->now)->gameDay);
        self::assertStringNotContainsString('Dev tool used', $this->log());
    }

    /**
     * A browser logged in as a new player.
     */
    private function loggedIn(
        string $email = 'ash@example.com',
        string $name = 'Ash',
        bool $admin = false,
        string $environment = 'development',
    ): Browser {
        $this->makePlayer($email, name: $name);
        if ($admin) {
            self::assertTrue($this->players()->setAdmin($email, true));
        }

        $browser = $this->browser($environment);
        $this->assertRedirect('/town', $browser->post('/login', ['email' => $email, 'password' => self::PASSWORD]));

        return $browser;
    }

    private function browser(string $environment): Browser
    {
        $root = (string) realpath(self::ROOT);
        $config = (new ConfigLoader($root))->fromArray([
            'app' => ['env' => $environment, 'url' => 'https://dev.example.test', 'test_error_button' => false],
            'db' => self::settings(),
            'session' => ['secure' => true],
            'log' => ['path' => $this->logger->path()],
            'mail' => ['transport' => $environment === 'production' ? 'smtp' : 'log', 'smtp' => ['host' => 'smtp.example.test', 'port' => 465, 'user' => 'unused', 'password' => 'unused']],
            'content' => ['path' => ''],
        ]);

        return new Browser(fn (ArraySessionStore $session): App => new App(
            $root,
            $config,
            $this->logger,
            $session,
            $this->clock,
            FakeHttpClient::clean(),
        ));
    }

    private function states(): PlayerStates
    {
        return new PlayerStates($this->db, $this->clock, Balance::load(self::ROOT . '/config/balance.php'), Catalog::load(self::ROOT . '/config'));
    }

    private function id(string $email): int
    {
        $player = $this->players()->findByEmail($email);
        self::assertNotNull($player);

        return $player->id;
    }

    private function log(): string
    {
        return is_file($this->logger->path()) ? (string) file_get_contents($this->logger->path()) : '';
    }

    private function assertRedirect(string $location, Response $response): void
    {
        self::assertContains($response->status, [302, 303], $response->body);
        self::assertSame($location, $response->header('Location'));
    }

    private static function order(string $day): string
    {
        return DailyLine::pick((new ContentLoader(self::SAMPLE))->dialogueLines('harlan', 'standing_orders'), $day, 'harlan');
    }

    /**
     * The day's loudspeaker line. Every player here has Bakalar beaten (StoryStart::Done), so the
     * loudspeaker plays its after-Bakalar set.
     */
    private static function loudspeaker(string $day): string
    {
        return DailyLine::pick((new ContentLoader(self::SAMPLE))->dialogueLines('after-bakalar', 'loudspeaker'), $day, 'after-bakalar');
    }
}
