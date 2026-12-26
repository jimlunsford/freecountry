<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Game;

use FreeCountry\App;
use FreeCountry\Balance\Balance;
use FreeCountry\Config\ConfigLoader;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Patrol\PatrolRules;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Game\Town\Stash;
use FreeCountry\Game\Town\TownRefusal;
use FreeCountry\Game\Town\TownRefused;
use FreeCountry\Http\Response;
use FreeCountry\Support\Time;
use FreeCountry\Tests\Support\AccountTestCase;
use FreeCountry\Tests\Support\ArraySessionStore;
use FreeCountry\Tests\Support\Browser;
use FreeCountry\Tests\Support\FakeHttpClient;
use FreeCountry\Tests\Support\ScriptedDice;

/**
 * The stash in the safehouse: Stash all, stash an amount, take an amount out, the limits, and
 * what stops a move. On the server, then through whole requests. A new player carries 50
 * supplies and has an empty stash. The test clock starts at 1000 EST on Dec 3, 2026.
 */
final class StashTest extends AccountTestCase
{
    private int $playerId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->playerId = $this->makePlayer()->id;
        // A board without the stash job, so no job's pay lands in the supplies these tests count.
        // BoardsTest tests the stash job.
        $this->boards($this->states())->setBoard($this->playerId, ['riflemen', 'scouts', 'wins'], $this->now);
    }

    public function testStashAllPutsEverythingCarriedInTheStash(): void
    {
        $state = $this->stash()->stashAll($this->playerId, 50, 0, $this->now)->state;

        self::assertSame([0, 50], [$state->supplies, $state->stashed]);
        self::assertSame([0, 50], $this->supplies());
        self::assertStringContainsString('INFO Stash', $this->log());
        self::assertStringContainsString('"action":"stash-all","supplies":50,"carried_now":0,"stashed_now":50', $this->log());
    }

    public function testStashAnAmountAndTakeAnAmountOut(): void
    {
        $this->stash()->stash($this->playerId, 50, 0, 20, $this->now);
        self::assertSame([30, 20], $this->supplies());

        $this->stash()->takeOut($this->playerId, 30, 20, 5, $this->now);
        self::assertSame([35, 15], $this->supplies());

        $this->stash()->stash($this->playerId, 35, 15, 35, $this->now);
        self::assertSame([0, 50], $this->supplies(), 'All of it, as an amount.');

        $this->stash()->takeOut($this->playerId, 0, 50, 50, $this->now);
        self::assertSame([50, 0], $this->supplies(), 'All of it back out.');
    }

    public function testNeverMoreThanThePlayerHasAndNeverBelowZero(): void
    {
        $stash = $this->stash();

        $this->assertRefused(TownRefusal::NotAnAmount, fn () => $stash->stash($this->playerId, 50, 0, 0, $this->now));
        $this->assertRefused(TownRefusal::NotAnAmount, fn () => $stash->stash($this->playerId, 50, 0, -5, $this->now));
        $this->assertRefused(TownRefusal::MoreThanCarried, fn () => $stash->stash($this->playerId, 50, 0, 51, $this->now));
        $this->assertRefused(TownRefusal::NothingStashed, fn () => $stash->takeOut($this->playerId, 50, 0, 1, $this->now));
        $this->assertRefused(TownRefusal::NotAnAmount, fn () => $stash->takeOut($this->playerId, 50, 0, 0, $this->now));
        self::assertSame([50, 0], $this->supplies());

        $stash->stash($this->playerId, 50, 0, 30, $this->now);
        $this->assertRefused(TownRefusal::MoreThanStashed, fn () => $stash->takeOut($this->playerId, 20, 30, 31, $this->now));

        $stash->stashAll($this->playerId, 20, 30, $this->now);
        $this->assertRefused(TownRefusal::NothingToStash, fn () => $stash->stashAll($this->playerId, 0, 50, $this->now));
        $this->assertRefused(TownRefusal::NothingToStash, fn () => $stash->stash($this->playerId, 0, 50, 1, $this->now));
        self::assertSame([0, 50], $this->supplies());
    }

    public function testNoPlaceHoldsMoreThanTheColumnCan(): void
    {
        $this->states()->setStashed($this->playerId, PlayerStates::MAX_SUPPLIES, $this->now);

        $this->assertRefused(TownRefusal::TooMuch, fn () => $this->stash()->stash($this->playerId, 50, PlayerStates::MAX_SUPPLIES, 1, $this->now));
        self::assertSame([50, PlayerStates::MAX_SUPPLIES], $this->supplies());

        $this->states()->setStashed($this->playerId, 10, $this->now);
        $this->states()->addSupplies($this->playerId, PlayerStates::MAX_SUPPLIES - 50, $this->now);
        $this->assertRefused(TownRefusal::TooMuch, fn () => $this->stash()->takeOut($this->playerId, PlayerStates::MAX_SUPPLIES, 10, 1, $this->now));
        self::assertSame([PlayerStates::MAX_SUPPLIES, 10], $this->supplies());
    }

    public function testNothingMovesWhileAFightOrAnEventIsOpen(): void
    {
        $stash = $this->stash();
        $this->states()->setStashed($this->playerId, 10, $this->now);

        foreach (['fight' => TownRefusal::FightOpen, 'event' => TownRefusal::EventOpen] as $status => $refusal) {
            $this->patrolIs($status);
            $this->assertRefused($refusal, fn () => $stash->stashAll($this->playerId, 50, 10, $this->now));
            $this->assertRefused($refusal, fn () => $stash->stash($this->playerId, 50, 10, 5, $this->now));
            $this->assertRefused($refusal, fn () => $stash->takeOut($this->playerId, 50, 10, 5, $this->now));
        }
        self::assertSame([50, 10], $this->supplies());

        $this->patrolIs('lost');
        $stash->stashAll($this->playerId, 50, 10, $this->now);
        self::assertSame([0, 60], $this->supplies(), 'Back in town, it moves.');
    }

    public function testTheStashWorksWhileOutUntil0400(): void
    {
        $this->states()->setOutUntilReset($this->playerId, true, $this->now);

        $this->stash()->stash($this->playerId, 50, 0, 20, $this->now);

        self::assertSame([30, 20], $this->supplies());
    }

    public function testADoubleTapMovesSuppliesOnce(): void
    {
        $stash = $this->stash();

        $stash->stash($this->playerId, 50, 0, 20, $this->now);
        $this->assertRefused(TownRefusal::StashStale, fn () => $stash->stash($this->playerId, 50, 0, 20, $this->now));
        self::assertSame([30, 20], $this->supplies());

        $stash->takeOut($this->playerId, 30, 20, 10, $this->now);
        $this->assertRefused(TownRefusal::StashStale, fn () => $stash->takeOut($this->playerId, 30, 20, 10, $this->now));
        self::assertSame([40, 10], $this->supplies());

        $stash->stashAll($this->playerId, 40, 10, $this->now);
        $this->assertRefused(TownRefusal::StashStale, fn () => $stash->stashAll($this->playerId, 40, 10, $this->now));
        self::assertSame([0, 50], $this->supplies());
        self::assertSame(3, substr_count($this->log(), 'INFO Stash'));
    }

    public function testAFormForOtherSuppliesIsRefused(): void
    {
        $this->assertRefused(TownRefusal::StashStale, fn () => $this->stash()->stash($this->playerId, 40, 0, 20, $this->now));
        $this->assertRefused(TownRefusal::StashStale, fn () => $this->stash()->stashAll($this->playerId, 50, 5, $this->now));
        self::assertSame([50, 0], $this->supplies());
    }

    public function testTheSafehouseTabOpensTheStash(): void
    {
        $page = $this->loggedIn()->get('/safehouse');

        self::assertSame(200, $page->status);
        foreach ([
            '<h1 class="scr__title scr__title--m">Safehouse</h1>',
            'href="/safehouse" aria-current="page"',
            'scene-safehouse.svg',
            '<p class="aside">Placeholder safehouse walk in line.</p>',
            'What you stash stays here. A loss takes only what you carry.',
            'Supplies carried',
            '050',
            'Supplies stashed',
            '000',
            'action="/safehouse/stash"',
            'You carry 50.',
            'Your stash holds 0.',
            'inputmode="numeric"',
            '<span>Take out</span><span class="btn__note">Stash is empty</span>',
            'action="/safehouse/stash-all"',
            '<span>Stash all</span><span class="btn__note">50 supplies into the stash</span>',
        ] as $expected) {
            self::assertStringContainsString($expected, $page->body);
        }
        self::assertStringContainsString('action="/safehouse/take-out"', $page->body, 'The form is there, with its button off.');
        self::assertMatchesRegularExpression(
            '#<span>Stash all</span>.*What you stash stays here\..*Placeholder safehouse walk in line\.#s',
            $page->body,
            'What the player can do comes first, then how the stash works, then the walk-in line.',
        );
    }

    public function testStashingAndTakingOutThroughTheForms(): void
    {
        $browser = $this->loggedIn();

        $this->assertRedirect('/safehouse', $browser->post('/safehouse/stash', ['carried' => '50', 'stashed' => '0', 'amount' => '20']));
        self::assertStringContainsString('Stashed 20 supplies. You carry 30, and your stash holds 20.', $browser->get('/safehouse')->body);

        $this->assertRedirect('/safehouse', $browser->post('/safehouse/take-out', ['carried' => '30', 'stashed' => '20', 'amount' => ' 5 ']));
        self::assertStringContainsString('Took out 5 supplies. You carry 35, and your stash holds 15.', $browser->get('/safehouse')->body);

        $this->assertRedirect('/safehouse', $browser->post('/safehouse/stash-all', ['carried' => '35', 'stashed' => '15', 'back' => 'safehouse']));
        $page = $browser->get('/safehouse')->body;
        self::assertStringContainsString('<span class="notice__tag">Done</span>', $page);
        self::assertStringContainsString('Stashed 35 supplies. Your stash holds 50.', $page);
        self::assertStringContainsString('<span>Stash all</span><span class="btn__note">Nothing carried</span>', $page);
        self::assertSame([0, 50], $this->supplies());
    }

    public function testStashAllOnTheTownScreenIsOneTap(): void
    {
        $browser = $this->loggedIn();

        $this->assertRedirect('/town', $browser->post('/safehouse/stash-all', ['carried' => '50', 'stashed' => '0', 'back' => 'town']));
        $town = $browser->get('/town')->body;

        self::assertStringContainsString('Stashed 50 supplies. Your stash holds 50.', $town);
        self::assertStringContainsString('<span>Stash all</span><span class="btn__note">Nothing carried</span>', $town);
        self::assertSame([0, 50], $this->supplies());
    }

    public function testStashAllGoesBackOnlyToTheTownOrTheSafehouse(): void
    {
        $browser = $this->loggedIn();

        $this->assertRedirect('/safehouse', $browser->post('/safehouse/stash-all', ['carried' => '50', 'stashed' => '0', 'back' => 'https://example.com/']));
        self::assertSame([0, 50], $this->supplies());
    }

    public function testBadAmountsAreRefusedWithAReason(): void
    {
        $browser = $this->loggedIn();

        foreach ([
            ['/safehouse/stash', 'lots', 'Enter a whole number of supplies, 1 or more.'],
            ['/safehouse/stash', '', 'Enter a whole number of supplies, 1 or more.'],
            ['/safehouse/stash', '0', 'Enter a whole number of supplies, 1 or more.'],
            ['/safehouse/stash', '-5', 'Enter a whole number of supplies, 1 or more.'],
            ['/safehouse/stash', '2.5', 'Enter a whole number of supplies, 1 or more.'],
            ['/safehouse/stash', '51', 'That is more than you carry.'],
            ['/safehouse/stash', '99999999999999999999', 'Enter a whole number of supplies, 1 or more.'],
            ['/safehouse/take-out', '1', 'Your stash is empty.'],
        ] as [$path, $amount, $message]) {
            $this->assertRedirect('/safehouse', $browser->post($path, ['carried' => '50', 'stashed' => '0', 'amount' => $amount]));
            $page = $browser->get('/safehouse')->body;
            self::assertStringContainsString('<span class="notice__tag">Alert</span>', $page, $amount);
            self::assertStringContainsString($message, $page, $amount);
        }
        self::assertSame([50, 0], $this->supplies());
    }

    public function testADoubleTapKeepsTheFirstTapsNotice(): void
    {
        $browser = $this->loggedIn();
        $form = ['carried' => '50', 'stashed' => '0', 'amount' => '20'];

        $this->assertRedirect('/safehouse', $browser->post('/safehouse/stash', $form));
        $this->assertRedirect('/safehouse', $browser->post('/safehouse/stash', $form));
        $page = $browser->get('/safehouse')->body;

        self::assertStringContainsString('Stashed 20 supplies. You carry 30, and your stash holds 20.', $page);
        self::assertStringNotContainsString('out of date', $page);
        self::assertSame([30, 20], $this->supplies());
    }

    public function testAStaleFormMovesNothingAndSaysWhy(): void
    {
        $browser = $this->loggedIn();

        foreach ([
            ['carried' => '40', 'stashed' => '0', 'amount' => '20'],
            ['carried' => '50', 'amount' => '20'],
        ] as $form) {
            $this->assertRedirect('/safehouse', $browser->post('/safehouse/stash', $form));
            $page = $browser->get('/safehouse')->body;
            self::assertStringContainsString('<span class="notice__tag">Note</span>', $page);
            self::assertStringContainsString('That page was out of date: your supplies had changed. Nothing moved. Here is where they stand.', $page);
        }
        self::assertSame([50, 0], $this->supplies());
    }

    public function testAnOpenFightLocksTheStashOnEveryScreen(): void
    {
        $this->patrolIs('fight');
        $browser = $this->loggedIn();

        $safehouse = $browser->get('/safehouse')->body;
        self::assertStringContainsString('Finish your fight first.', $safehouse);
        self::assertStringContainsString('<span>Stash all</span><span class="btn__note">Fight in progress</span>', $safehouse);
        self::assertStringNotContainsString('action="/safehouse/stash"', $safehouse);
        self::assertStringContainsString('<span>Stash all</span><span class="btn__note">Fight in progress</span>', $browser->get('/town')->body);

        $this->assertRedirect('/safehouse', $browser->post('/safehouse/stash', ['carried' => '50', 'stashed' => '0', 'amount' => '20']));
        self::assertStringContainsString('<span class="notice__tag">Alert</span>', $browser->get('/safehouse')->body);
        self::assertSame([50, 0], $this->supplies());
    }

    public function testTheSafehouseIsForPlayersWhoAreLoggedIn(): void
    {
        $browser = $this->browser();

        $this->assertRedirect('/login', $browser->get('/safehouse'));
        foreach (['/safehouse/stash-all', '/safehouse/stash', '/safehouse/take-out'] as $path) {
            $this->assertRedirect('/login', $browser->post($path, ['carried' => '50', 'stashed' => '0', 'amount' => '1']));
        }
        self::assertSame([50, 0], $this->supplies());
    }

    /**
     * Carried and stashed supplies, as they stand now.
     *
     * @return list<int>
     */
    private function supplies(): array
    {
        $state = $this->state();

        return [$state->supplies, $state->stashed];
    }

    /**
     * Give the player a latest patrol with this status. The stash reads only the status.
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
     * @param \Closure(): mixed $action
     */
    private function assertRefused(TownRefusal $refusal, \Closure $action): void
    {
        try {
            $action();
            self::fail('Expected the refusal ' . $refusal->name);
        } catch (TownRefused $exception) {
            self::assertSame($refusal, $exception->refusal);
        }
    }

    private function stash(): Stash
    {
        $balance = $this->balance();
        $dice = new ScriptedDice();
        $patrols = new Patrols(
            $this->db,
            $this->states(),
            Catalog::load(self::ROOT . '/config'),
            PatrolRules::fromBalance($balance),
            new Combat(CombatRules::fromBalance($balance), $dice),
            $dice,
            $this->logger,
            $this->stories($balance),
            $this->boards($this->states(), $balance),
        );

        return new Stash($this->db, $this->states(), $patrols, $this->boards($this->states(), $balance), $this->logger);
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

    private function loggedIn(): Browser
    {
        $browser = $this->browser();
        $this->assertRedirect('/town', $browser->post('/login', ['email' => 'ash@example.com', 'password' => self::PASSWORD]));

        return $browser;
    }

    private function browser(): Browser
    {
        $root = (string) realpath(self::ROOT);
        $config = (new ConfigLoader($root))->fromArray([
            'app' => ['env' => 'development', 'url' => 'https://dev.example.test', 'test_error_button' => false],
            'db' => self::settings(),
            'session' => ['secure' => true],
            'log' => ['path' => $this->logger->path()],
            'mail' => ['transport' => 'log', 'smtp' => ['host' => 'smtp.example.test', 'port' => 465, 'user' => 'unused', 'password' => 'unused']],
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

    private function log(): string
    {
        return is_file($this->logger->path()) ? (string) file_get_contents($this->logger->path()) : '';
    }

    private function assertRedirect(string $location, Response $response): void
    {
        self::assertContains($response->status, [302, 303], $response->body);
        self::assertSame($location, $response->header('Location'));
    }
}
