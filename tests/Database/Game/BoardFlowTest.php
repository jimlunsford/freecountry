<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Game;

use FreeCountry\App;
use FreeCountry\Balance\Balance;
use FreeCountry\Config\ConfigLoader;
use FreeCountry\Game\Board\Boards;
use FreeCountry\Game\Board\PlayerBoard;
use FreeCountry\Game\Board\WindNews;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Http\Response;
use FreeCountry\Tests\Support\AccountTestCase;
use FreeCountry\Tests\Support\ArraySessionStore;
use FreeCountry\Tests\Support\Browser;
use FreeCountry\Tests\Support\FakeHttpClient;
use FreeCountry\Tests\Support\ScriptedDice;

/**
 * The safehouse board and the second wind on the screens, through whole requests, with the sample
 * content and scripted dice: the board in the Safehouse, the jobs done in the town, a result that
 * finishes a job, the second wind's button while out until 0400, and the dev tools. The test clock
 * starts at 1000 EST on Dec 3, 2026, whose board is other-wins, stash and no-fall-back.
 *
 * Every fight here is with the motor rifleman on a Patrol: health 30. The player hits 93 percent
 * of the time, for 13 at a swing of 125. It hits back 89 percent of the time, for 10 at 100.
 */
final class BoardFlowTest extends AccountTestCase
{
    private const SEED = 4242;

    /** The rifleman's place in the Patrol role weights: after 22 for scouts. */
    private const RIFLEMAN_ON_PATROL = 23;

    /** A win's last roll, for a drop: 1 in gear.drop_one_in.patrol drops, so 2 doesn't. */
    private const NO_DROP = 2;

    private ScriptedDice $dice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dice = new ScriptedDice();
    }

    public function testTheSafehouseShowsTheBoardAndTheSecondWindsAndTheTownCountsTheJobsDone(): void
    {
        $browser = $this->loggedIn();

        $safehouse = $browser->get('/safehouse')->body;
        foreach ([
            '<h2 class="label" id="board-title">Sample board</h2>',
            'Placeholder board line.',
            'Placeholder job (other-wins).',
            'Placeholder job (stash), 100 times.',
            'Placeholder job (no-fall-back), 3 times.',
            '<p class="job__count readout">0 of 1</p>',
            '<p class="job__count readout">0 of 100</p>',
            '<p class="job__count readout">0 of 3</p>',
            '<p class="job__pay">Pays 10 supplies</p>',
            '0 of 3 done today. New jobs at 0400 EST.',
            '<h2 class="label" id="second-winds-title">Sample second wind</h2>',
            'Placeholder second wind line (card).',
            '<dt class="haul__what">Held</dt><dd class="readout">0 of 2</dd>',
            '<dt class="haul__what">Full boards</dt><dd class="readout">0</dd>',
            'Every 10 full boards give one. 10 more to the next.',
        ] as $expected) {
            self::assertStringContainsString($expected, $safehouse);
        }
        self::assertStringNotContainsString('badge--player">Done', $safehouse);

        $link = '<a class="btn scr__board" href="/safehouse#board"><span class="btn__label"><span>Sample board</span><span class="btn__note">%s</span></span></a>';
        self::assertStringContainsString(sprintf($link, '0 of 3 jobs done today'), $browser->get('/town')->body);

        // Stash all from the town: 150 finishes the stash job, and the town says so.
        $this->carry(150);
        $this->assertRedirect('/town', $browser->post('/safehouse/stash-all', ['carried' => '150', 'stashed' => '0', 'back' => 'town']));
        $town = $browser->get('/town')->body;
        foreach ([
            'Stashed 150 supplies. Your stash holds 150.',
            'Placeholder job (stash), 100 times. <span class="badge badge--player">Done</span>',
            '+10 supplies',
            'Paid into what you carry.',
            sprintf($link, '1 of 3 jobs done today'),
        ] as $expected) {
            self::assertStringContainsString($expected, $town);
        }
        self::assertMatchesRegularExpression('/Placeholder done line (one|two)\./', $town);
        self::assertSame([10, 150], [$this->state()->supplies, $this->state()->stashed]);
        self::assertStringNotContainsString('+10 supplies', $browser->get('/town')->body, 'Shown once.');
        self::assertStringContainsString('<p class="job__count readout">100 of 100</p>', $browser->get('/safehouse')->body);
        self::assertStringContainsString('<span class="badge badge--player">Done</span>', $browser->get('/safehouse')->body);
    }

    public function testAResultShowsTheJobItFinishedAndItsPay(): void
    {
        $browser = $this->loggedIn();
        $this->boardStore()->setBoard($this->playerId(), ['riflemen', 'wins', 'scouts'], $this->now);

        $this->startFight($browser);
        $this->dice->then(1, 125, 90, 1, 125, 90, 1, 125, self::NO_DROP);
        $this->assertRedirect('/patrol/result', $browser->post('/patrol/move', ['patrol' => '1', 'round' => '0', 'move' => 'fight-it-out']));

        $result = $browser->get('/patrol/result')->body;
        foreach (['Sample board', 'Placeholder job (riflemen), 1 times. <span class="badge badge--player">Done</span>', '+10 supplies', 'Paid into what you carry.'] as $expected) {
            self::assertStringContainsString($expected, $result);
        }
        self::assertSame(self::doneLines($result), self::doneLines($browser->get('/patrol/result')->body), 'A reload shows the same.');
        self::assertSame(['riflemen'], $this->board()->done);
        self::assertSame(['riflemen' => 1, 'wins' => 1], $this->board()->progress);
    }

    public function testASecondWindFromTheLossResultTheTownAndTheAidStation(): void
    {
        $browser = $this->loggedIn();
        $this->boardStore()->giveWindAs($this->playerId(), WindNews::FromBoard, $this->now);
        self::assertStringNotContainsString('action="/second-wind"', $browser->get('/town')->body, 'Only while out.');

        $this->lose($browser);
        $button = '<span>Use one</span><span class="btn__note">Back on your feet at 50 health</span>';
        $result = $browser->get('/patrol/result')->body;
        foreach (['Sample second wind', 'You hold 1 of 2. One a day.', $button, '<input type="hidden" name="day" value="2026-12-03">', '<input type="hidden" name="held" value="1">', '<input type="hidden" name="back" value="town">'] as $expected) {
            self::assertStringContainsString($expected, $result);
        }
        self::assertStringContainsString($button, $browser->get('/town')->body);
        $aid = $browser->get('/aid-station')->body;
        self::assertStringContainsString($button, $aid);
        self::assertStringContainsString('<input type="hidden" name="back" value="aid-station">', $aid);

        // A double tap: the second form finds the page out of date and says nothing more.
        $form = ['day' => '2026-12-03', 'held' => '1', 'back' => 'aid-station'];
        $this->assertRedirect('/aid-station', $browser->post('/second-wind', $form));
        $this->assertRedirect('/aid-station', $browser->post('/second-wind', $form));
        $after = $browser->get('/aid-station')->body;
        self::assertStringContainsString('Placeholder second wind line (used). Back on your feet at 50 health.', $after);
        self::assertStringNotContainsString('That page was out of date', $after);
        self::assertSame([50, false, 0], [$this->state()->health, $this->state()->outUntilReset, $this->state()->supplies]);
        self::assertSame(0, $this->board()->secondWinds);

        // Out again the same day: the "already used" line, and no button.
        $this->boardStore()->giveWindAs($this->playerId(), WindNews::FromBoss, $this->now);
        $this->lose($browser, 1);
        $again = $browser->get('/patrol/result')->body;
        self::assertStringContainsString('Placeholder second wind line (already_used).', $again);
        self::assertStringNotContainsString('action="/second-wind"', $again);
        $this->assertRedirect('/town', $browser->post('/second-wind', ['day' => '2026-12-03', 'held' => '1', 'back' => 'town']));
        self::assertStringContainsString('Placeholder second wind line (already_used).', $browser->get('/town')->body);
        self::assertSame(1, $this->board()->secondWinds);
    }

    public function testTheBoardDevToolsAndEveryUseIsLogged(): void
    {
        $browser = $this->loggedIn(admin: true);
        $tools = $browser->get('/dev/tools')->body;
        foreach (['Your board', "Set today's board", 'Set the full-board days', 'The day&#039;s own'] as $expected) {
            self::assertStringContainsString($expected, $tools);
        }

        // Each tool, its message, and the line its news shows, if any.
        foreach ([
            [['tool' => 'board-set', 'job1' => 'riflemen', 'job2' => 'scouts', 'job3' => 'wins'], "Today's board is set: riflemen, scouts, wins. Progress on it starts at 0. At 0400 the day's own board comes back.", null],
            [['tool' => 'board-set', 'job1' => 'riflemen', 'job2' => 'riflemen', 'job3' => 'wins'], 'Pick 3 different jobs.', null],
            [['tool' => 'job-finish', 'value' => 'riflemen'], 'Finished riflemen. It paid 10 supplies into what you carry. 1 of 3 done today.', 'Placeholder job (riflemen), 1 times.'],
            [['tool' => 'job-finish', 'value' => 'events'], '"events" is not on your board today.', null],
            [['tool' => 'full-boards', 'value' => '9'], 'Full-board days set to 9. The next full board is day 10, and day 10 gives a second wind.', null],
            [['tool' => 'full-boards', 'value' => 'x'], 'Enter a whole number.', null],
            [['tool' => 'job-finish', 'value' => 'scouts'], 'Finished scouts.', null],
            [['tool' => 'job-finish', 'value' => 'wins'], 'Finished wins. It paid 10 supplies into what you carry. 3 of 3 done today. A full board: 10 full-board days so far.', 'Placeholder second wind line (earned_board).'],
            [['tool' => 'wind-boss'], 'A second wind, as from a boss. You hold 2.', 'Placeholder second wind line (earned_boss).'],
            [['tool' => 'wind-board'], 'You hold 2 already, the most, so nothing came.', 'Placeholder second wind line (holding_two).'],
            [['tool' => 'wind-clear'], 'Used today is cleared. You hold 2 second winds.', null],
            [['tool' => 'board-clear'], "Back to the day's own board: other-wins, stash, no-fall-back. Progress on it starts at 0.", null],
        ] as [$form, $message, $news]) {
            $this->assertRedirect('/dev/tools', $browser->post('/dev/tools', $form));
            $page = $browser->get('/dev/tools')->body;
            self::assertStringContainsString(htmlspecialchars($message, ENT_QUOTES), $page, $form['tool']);
            if ($news !== null) {
                self::assertStringContainsString($news, $page, $form['tool']);
            }
        }

        self::assertSame([10, 2], [$this->board()->fullBoards, $this->board()->secondWinds]);
        self::assertSame(80, $this->state()->supplies, 'Each job paid 10.');
        self::assertSame(12, substr_count($this->log(), 'Dev tool used'), 'Every use is logged.');
    }

    public function testTheBoardDevToolsDoNotExistInProduction(): void
    {
        $browser = $this->loggedIn(admin: true, environment: 'production');

        foreach (['board-set', 'board-clear', 'job-finish', 'full-boards', 'wind-board', 'wind-boss', 'wind-clear'] as $tool) {
            self::assertSame(404, $browser->post('/dev/tools', ['tool' => $tool, 'value' => 'stash', 'job1' => 'riflemen', 'job2' => 'scouts', 'job3' => 'wins'])->status, $tool);
        }
        self::assertSame([0, 0, []], [$this->board()->fullBoards, $this->board()->secondWinds, $this->board()->done]);
        self::assertStringNotContainsString('Dev tool used', $this->log());
    }

    /**
     * The done lines on a page, in order.
     *
     * @return list<string>
     */
    private static function doneLines(string $page): array
    {
        preg_match_all('/Placeholder done line (?:one|two)\./', $page, $matches);

        return $matches[0];
    }

    /**
     * Start a Patrol that runs into the motor rifleman: no event, a rifleman, Russia, and the seed.
     */
    private function startFight(Browser $browser, int $serial = 0): void
    {
        $this->dice->then(100, self::RIFLEMAN_ON_PATROL, 1, 0, self::SEED);
        $this->assertRedirect('/patrol', $browser->post('/patrol', ['risk' => 'patrol', 'patrol' => (string) $serial]));
    }

    /**
     * Lose a fight to the motor rifleman, from 8 health: a miss, then its hit for 10.
     */
    private function lose(Browser $browser, int $serial = 0): void
    {
        $this->states()->setHealth($this->playerId(), 8, $this->now);
        $this->startFight($browser, $serial);
        $this->dice->then(94, 1, 100);
        $this->assertRedirect('/patrol/result', $browser->post('/patrol/move', ['patrol' => (string) ($serial + 1), 'round' => '0', 'move' => 'attack']));
        self::assertTrue($this->state()->outUntilReset);
    }

    private function loggedIn(bool $admin = false, string $environment = 'development'): Browser
    {
        $this->makePlayer();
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

    private function playerId(): int
    {
        $player = $this->players()->findByEmail('ash@example.com');
        self::assertNotNull($player);

        return $player->id;
    }

    private function boardStore(): Boards
    {
        return $this->boards($this->states());
    }

    private function board(): PlayerBoard
    {
        return $this->boardStore()->current($this->playerId(), $this->state()->gameDay);
    }

    private function states(): PlayerStates
    {
        return new PlayerStates($this->db, $this->clock, Balance::load(self::ROOT . '/config/balance.php'), Catalog::load(self::ROOT . '/config'));
    }

    private function state(): PlayerState
    {
        return $this->states()->current($this->playerId(), $this->now);
    }

    /**
     * Set the supplies the player carries, as a patrol would.
     */
    private function carry(int $supplies): void
    {
        $states = $this->states();
        $this->db->transaction(function () use ($states, $supplies): void {
            $states->save($states->lock($this->playerId(), $this->now)->with(supplies: $supplies), $this->now);
        });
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
