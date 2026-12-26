<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Game;

use FreeCountry\App;
use FreeCountry\Balance\Balance;
use FreeCountry\Config\ConfigLoader;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Content\Lines;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\DailyLine;
use FreeCountry\Game\Heal;
use FreeCountry\Game\Patrol\PatrolRules;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Game\Town\AidStation;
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
 * The aid station: the heal and its price, carried supplies first and then stashed ones, and
 * what stops a heal. On the server, then through whole requests with the sample content. The
 * aid station's price is 1 supply a point of health. The test clock starts at 1000 EST on
 * Dec 3, 2026: game day 2026-12-03, 18 hours before the next 0400.
 */
final class AidStationTest extends AccountTestCase
{
    private const SAMPLE = self::ROOT . '/content-sample';

    private int $playerId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->playerId = $this->makePlayer()->id;
    }

    public function testAHealCostsAPointOfHealthASupplyAndPaysFromWhatIsCarried(): void
    {
        $this->hurt(40, carried: 100, stashed: 0);

        $heal = $this->aidStation()->heal($this->playerId, 100, 0, 60, $this->now);

        self::assertEquals(new Heal(60, 60, 60, 60, 0), $heal);
        self::assertSame([100, 40, 0], $this->numbers());
        self::assertStringContainsString('INFO Aid station heal', $this->log());
        self::assertStringContainsString('"health":60,"missing":60,"cost":60,"from_carried":60,"from_stash":0', $this->log());
    }

    public function testTheStashPaysWhatCarriedSuppliesDoNot(): void
    {
        $this->hurt(40, carried: 25, stashed: 50);

        $heal = $this->aidStation()->heal($this->playerId, 25, 50, 60, $this->now);

        self::assertEquals(new Heal(60, 60, 60, 25, 35), $heal);
        self::assertSame([100, 0, 15], $this->numbers());
    }

    public function testAHealGoesAsFarAsTheSuppliesReach(): void
    {
        $this->hurt(40, carried: 10, stashed: 15);

        $heal = $this->aidStation()->heal($this->playerId, 10, 15, 25, $this->now);

        self::assertEquals(new Heal(25, 60, 25, 10, 15), $heal);
        self::assertTrue($heal->isPartial());
        self::assertSame([65, 0, 0], $this->numbers());
        $this->assertRefused(TownRefusal::NotEnoughSupplies, fn () => $this->aidStation()->heal($this->playerId, 0, 0, 0, $this->now));
    }

    public function testNoHealWhileOutUntil0400(): void
    {
        $this->hurt(40, carried: 100, stashed: 0);
        $this->states()->setOutUntilReset($this->playerId, true, $this->now);

        $this->assertRefused(TownRefusal::OutUntilReset, fn () => $this->aidStation()->heal($this->playerId, 100, 0, 60, $this->now));
        self::assertSame([40, 100, 0], $this->numbers());
    }

    public function testNoHealWhileAFightOrAnEventIsOpen(): void
    {
        $this->hurt(40, carried: 100, stashed: 0);

        $this->patrolIs('fight');
        $this->assertRefused(TownRefusal::FightOpen, fn () => $this->aidStation()->heal($this->playerId, 100, 0, 60, $this->now));

        $this->patrolIs('event');
        $this->assertRefused(TownRefusal::EventOpen, fn () => $this->aidStation()->heal($this->playerId, 100, 0, 60, $this->now));

        $this->patrolIs('won');
        $this->aidStation()->heal($this->playerId, 100, 0, 60, $this->now);
        self::assertSame([100, 40, 0], $this->numbers(), 'Back in town, it heals.');
    }

    public function testFullHealthNeedsNoHeal(): void
    {
        $this->assertRefused(TownRefusal::FullHealth, fn () => $this->aidStation()->heal($this->playerId, 50, 0, 0, $this->now));
        self::assertSame([100, 50, 0], $this->numbers());
    }

    public function testADoubleTapHealsAndChargesOnce(): void
    {
        $this->hurt(40, carried: 100, stashed: 0);

        $this->aidStation()->heal($this->playerId, 100, 0, 60, $this->now);
        $this->assertRefused(TownRefusal::HealStale, fn () => $this->aidStation()->heal($this->playerId, 100, 0, 60, $this->now));

        self::assertSame([100, 40, 0], $this->numbers());
        self::assertSame(1, substr_count($this->log(), 'Aid station heal'));
    }

    public function testAFormForOtherSuppliesIsRefused(): void
    {
        $this->hurt(40, carried: 100, stashed: 20);

        $this->assertRefused(TownRefusal::HealStale, fn () => $this->aidStation()->heal($this->playerId, 90, 20, 60, $this->now));
        $this->assertRefused(TownRefusal::HealStale, fn () => $this->aidStation()->heal($this->playerId, 100, 0, 60, $this->now));
        self::assertSame([40, 100, 20], $this->numbers());
    }

    public function testAHealNeverCostsMoreThanThePageShowed(): void
    {
        $this->hurt(40, carried: 100, stashed: 0);

        $this->assertRefused(TownRefusal::HealStale, fn () => $this->aidStation()->heal($this->playerId, 100, 0, 59, $this->now));
        self::assertSame([40, 100, 0], $this->numbers());
    }

    public function testHealthThatCameBackOnItsOwnLowersThePrice(): void
    {
        $this->hurt(40, carried: 100, stashed: 0);
        $this->advance(60 * 60);

        $heal = $this->aidStation()->heal($this->playerId, 100, 0, 60, $this->now);

        self::assertEquals(new Heal(35, 35, 35, 35, 0), $heal, '25 came back in the hour, so 35 is left to heal.');
        self::assertSame([100, 65, 0], $this->numbers());
    }

    public function testTheStationShowsTheHealAndItsCostBeforeTheTap(): void
    {
        $this->hurt(40, carried: 50, stashed: 30);

        $page = $this->loggedIn()->get('/aid-station');

        self::assertSame(200, $page->status);
        foreach ([
            '<h1 class="scr__title scr__title--m">Aid station</h1>',
            e(self::line('walk_in')),
            'Sample medic',
            e(self::line('hurt')),
            'portrait-reyes.svg',
            'scene-aid-station.svg',
            '040/100',
            'Supplies carried',
            '050',
            'Supplies stashed',
            '030',
            '<dt class="haul__what">Health back</dt><dd class="readout text-player">+60</dd>',
            '<dt class="haul__what">Cost in supplies</dt><dd class="readout text-loot">60</dd>',
            '50 from what you carry, then 10 from your stash.',
            'action="/aid-station/heal"',
            '<input type="hidden" name="carried" value="50">',
            '<input type="hidden" name="stashed" value="30">',
            '<input type="hidden" name="cost" value="60">',
            '<span>Heal to full</span><span class="btn__note">+60 health for 60 supplies</span>',
            'href="/town" aria-current="page"',
        ] as $expected) {
            self::assertStringContainsString($expected, $page->body);
        }
        self::assertStringNotContainsString('Your supplies reach', $page->body);
    }

    public function testEveryScreenShowsHealthAsItStandsNow(): void
    {
        $this->hurt(40, carried: 100, stashed: 0);
        $browser = $this->loggedIn();
        $this->advance(60 * 60);

        self::assertStringContainsString('065/100', $browser->get('/town')->body);
        $station = $browser->get('/aid-station')->body;
        self::assertStringContainsString('065/100', $station);
        self::assertStringContainsString('<span class="btn__note">+35 health for 35 supplies</span>', $station);
        self::assertStringContainsString('065/100', $browser->get('/safehouse')->body);
        self::assertStringContainsString('065/100', $browser->get('/patrol')->body);
    }

    public function testAHealShowsReyesLineAndWhatItDidOnce(): void
    {
        $this->hurt(40, carried: 50, stashed: 30);
        $browser = $this->loggedIn();

        $this->assertRedirect('/aid-station', $browser->post('/aid-station/heal', ['carried' => '50', 'stashed' => '30', 'cost' => '60']));
        $page = $browser->get('/aid-station')->body;

        foreach ([
            e(self::line('healed', ['cost' => 60, 'heal' => 60])),
            '<h2 class="label" id="aid-heal-title">Healed</h2>',
            '<dt class="haul__what">Health</dt><dd class="readout text-player">+60</dd>',
            '<dt class="haul__what">Supplies</dt><dd class="readout text-loot">-60</dd>',
            '50 from what you carry, then 10 from your stash.',
            '100/100',
            '<span class="btn__note">Health is full</span>',
        ] as $expected) {
            self::assertStringContainsString($expected, $page);
        }
        self::assertSame([100, 0, 20], $this->numbers());

        $again = $browser->get('/aid-station')->body;
        self::assertStringContainsString(e(self::line('full_health')), $again);
        self::assertStringNotContainsString('Healed', $again, 'A reload shows the station, not the heal again.');
    }

    public function testAPartialHealSaysHowFarTheSuppliesReach(): void
    {
        $this->hurt(40, carried: 10, stashed: 15);
        $browser = $this->loggedIn();

        $page = $browser->get('/aid-station')->body;
        self::assertStringContainsString(e(self::line('partial_heal', ['heal' => 25, 'cost' => 25])), $page, "Reyes's partial heal line, with the heal on offer.");
        self::assertStringNotContainsString(e(self::line('hurt')), $page);
        self::assertStringNotContainsString('Your supplies reach', $page, "Reyes's line replaces Phase 2's plain sentence.");
        self::assertStringContainsString('<span>Heal</span><span class="btn__note">+25 health for 25 supplies</span>', $page);
        self::assertStringContainsString('10 from what you carry, then 15 from your stash.', $page);

        $this->assertRedirect('/aid-station', $browser->post('/aid-station/heal', ['carried' => '10', 'stashed' => '15', 'cost' => '25']));
        self::assertSame([65, 0, 0], $this->numbers());

        $after = $browser->get('/aid-station')->body;
        self::assertStringContainsString('<dt class="haul__what">Health</dt><dd class="readout text-player">+25</dd>', $after);
        self::assertStringContainsString(e(self::line('partial_heal', ['heal' => 25, 'cost' => 25])), $after, 'After a partial heal, the partial heal line.');
        self::assertStringNotContainsString(e(self::line('healed', ['heal' => 25, 'cost' => 25])), $after);
        $next = $browser->get('/aid-station')->body;
        self::assertStringContainsString(e(self::line('not_enough_supplies')), $next);
        self::assertStringContainsString('<span>Heal</span><span class="btn__note">Not enough supplies</span>', $next);
        self::assertStringNotContainsString('action="/aid-station/heal"', $next);
    }

    public function testAtFullHealthThereIsNothingToHeal(): void
    {
        $page = $this->loggedIn()->get('/aid-station')->body;

        self::assertStringContainsString(e(self::line('full_health')), $page);
        self::assertStringContainsString('<span>Heal</span><span class="btn__note">Health is full</span>', $page);
        self::assertStringNotContainsString('action="/aid-station/heal"', $page);
    }

    public function testOutUntil0400ThereIsNoHealingAndTheCountdownShows(): void
    {
        $this->hurt(40, carried: 100, stashed: 0);
        $this->states()->setOutUntilReset($this->playerId, true, $this->now);
        $browser = $this->loggedIn();

        $page = $browser->get('/aid-station')->body;
        foreach ([
            e(self::line('out_until_reset')),
            'Out until 0400 EST. No healing until the new day.',
            'data-countdown="64800"',
            '18:00:00',
            '<span>Heal</span><span class="btn__note">Out until the new day</span>',
        ] as $expected) {
            self::assertStringContainsString($expected, $page);
        }
        self::assertStringNotContainsString('action="/aid-station/heal"', $page);

        $this->assertRedirect('/aid-station', $browser->post('/aid-station/heal', ['carried' => '100', 'stashed' => '0', 'cost' => '60']));
        self::assertStringContainsString('<span class="notice__tag">Alert</span>', $browser->get('/aid-station')->body);
        self::assertSame([40, 100, 0], $this->numbers());
    }

    public function testTheFirstVisitAfterALossGetsReyesWordOnce(): void
    {
        $this->states()->setOutUntilReset($this->playerId, true, $this->now);
        $browser = $this->loggedIn();

        $this->now = new \DateTimeImmutable('2026-12-04 09:00:00', new \DateTimeZone('UTC')); // 0400 EST
        $first = $browser->get('/aid-station')->body;
        self::assertStringContainsString(e(self::line('after_reset', day: '2026-12-04')), $first);

        $second = $browser->get('/aid-station')->body;
        self::assertStringContainsString(e(self::line('full_health', day: '2026-12-04')), $second);
        self::assertStringNotContainsString(e(self::line('after_reset', day: '2026-12-04')), $second);
    }

    public function testADoubleTapShowsTheHealOnceAndChargesOnce(): void
    {
        $this->hurt(40, carried: 100, stashed: 0);
        $browser = $this->loggedIn();
        $form = ['carried' => '100', 'stashed' => '0', 'cost' => '60'];

        $this->assertRedirect('/aid-station', $browser->post('/aid-station/heal', $form));
        $this->assertRedirect('/aid-station', $browser->post('/aid-station/heal', $form));
        $page = $browser->get('/aid-station')->body;

        self::assertStringContainsString(e(self::line('healed', ['cost' => 60, 'heal' => 60])), $page);
        self::assertStringNotContainsString('notice__tag', $page, 'The second tap adds no notice.');
        self::assertSame([100, 40, 0], $this->numbers());
    }

    public function testAStaleFormChargesNothingAndSaysWhy(): void
    {
        $this->hurt(40, carried: 100, stashed: 0);
        $browser = $this->loggedIn();

        foreach ([
            ['carried' => '90', 'stashed' => '0', 'cost' => '60'],
            ['carried' => '100', 'stashed' => '0', 'cost' => 'sixty'],
            ['carried' => '100', 'stashed' => '0'],
        ] as $form) {
            $this->assertRedirect('/aid-station', $browser->post('/aid-station/heal', $form));
            $page = $browser->get('/aid-station')->body;
            self::assertStringContainsString('<span class="notice__tag">Note</span>', $page);
            self::assertStringContainsString('That page was out of date: your supplies or health had changed. Nothing was charged. Here is the price now.', $page);
        }
        self::assertSame([40, 100, 0], $this->numbers());
    }

    public function testAnOpenFightClosesTheStation(): void
    {
        $this->hurt(40, carried: 100, stashed: 0);
        $this->patrolIs('fight');

        $page = $this->loggedIn()->get('/aid-station')->body;

        self::assertStringContainsString(e(self::line('patrol_open')), $page, "Reyes's line for a fight still open.");
        self::assertStringNotContainsString(e(self::line('hurt')), $page);
        self::assertStringNotContainsString('<span class="notice__tag">Alert</span>', $page, "Reyes's line replaces Phase 2's plain notice.");
        self::assertStringContainsString('<span>Heal</span><span class="btn__note">Fight in progress</span>', $page);
        self::assertStringNotContainsString('action="/aid-station/heal"', $page);
    }

    public function testAnOpenEventClosesTheStationWithTheSameLine(): void
    {
        $this->hurt(40, carried: 100, stashed: 0);
        $this->patrolIs('event');

        $page = $this->loggedIn()->get('/aid-station')->body;

        self::assertStringContainsString(e(self::line('patrol_open')), $page);
        self::assertStringNotContainsString('<span class="notice__tag">Alert</span>', $page);
        self::assertStringNotContainsString('action="/aid-station/heal"', $page);
    }

    public function testTheStationIsForPlayersWhoAreLoggedIn(): void
    {
        $browser = $this->browser();

        $this->assertRedirect('/login', $browser->get('/aid-station'));
        $this->assertRedirect('/login', $browser->post('/aid-station/heal', ['carried' => '50', 'stashed' => '0', 'cost' => '0']));
    }

    /**
     * Reyes's line for a moment, as the station picks it on this game day.
     *
     * @param array<string, int> $values
     */
    private static function line(string $moment, array $values = [], string $day = '2026-12-03'): string
    {
        $lines = (new ContentLoader(self::SAMPLE))->dialogueLines('aid-station', $moment);

        return Lines::fill(DailyLine::pick($lines, $day, 'aid-station:' . $moment), $values);
    }

    /**
     * Set health and supplies the way a patrol would.
     */
    private function hurt(int $health, int $carried, int $stashed): void
    {
        $states = $this->states();
        $this->db->transaction(function () use ($states, $health, $carried, $stashed): void {
            $state = $states->lock($this->playerId, $this->now);
            $states->save($state->with(health: $health, supplies: $carried, stashed: $stashed), $this->now);
        });
    }

    /**
     * Health, carried supplies and stashed supplies, as they stand now.
     *
     * @return list<int>
     */
    private function numbers(): array
    {
        $state = $this->state();

        return [$state->health, $state->supplies, $state->stashed];
    }

    /**
     * Give the player a latest patrol with this status. The station reads only the status.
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

    private function aidStation(): AidStation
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

        return new AidStation($this->db, $this->states(), $patrols, $this->logger);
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
