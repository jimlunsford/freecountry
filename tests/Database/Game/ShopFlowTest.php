<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Game;

use FreeCountry\Account\Background;
use FreeCountry\App;
use FreeCountry\Balance\Balance;
use FreeCountry\Config\ConfigLoader;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\DailyLine;
use FreeCountry\Game\Gear\OwnedItem;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Http\Response;
use FreeCountry\Tests\Support\AccountTestCase;
use FreeCountry\Tests\Support\ArraySessionStore;
use FreeCountry\Tests\Support\Browser;
use FreeCountry\Tests\Support\FakeHttpClient;
use FreeCountry\Tests\Support\ScriptedDice;

/**
 * Dutch's shop through whole requests, with the sample content: his lines, the shelf with its
 * prices and arrows, the captured piece, the items that need a higher level, the pack to sell,
 * and what each trade or refusal says. The test clock starts at 1000 EST on Dec 3, 2026, when the
 * captured piece is the Iranian cells' armor: the insurgent jacket at tier 1.
 *
 * The player is a nurse, with Dutch's plain prices, unless a test makes a mechanic.
 */
final class ShopFlowTest extends AccountTestCase
{
    private const SAMPLE = self::ROOT . '/content-sample';

    private const SEED = 4242;

    /** The rifleman's place in the Patrol role weights: after 22 for scouts. */
    private const RIFLEMAN_ON_PATROL = 23;

    private ScriptedDice $dice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dice = new ScriptedDice();
    }

    public function testTheShopShowsDutchTheCapturedPieceHisShelfAndThePack(): void
    {
        $page = $this->loggedIn()->get('/shop');

        self::assertSame(200, $page->status);
        foreach ([
            '<h1 class="scr__title scr__title--m">Dutch&#039;s garage</h1>',
            'href="/town" aria-current="page"',
            'scene-garage.svg',
            'portrait-dutch.svg',
            'Dutch sells his own gear, and one captured piece a day. He buys what is in your pack. You pay from what you carry first, then your stash.',
            '<p class="label says__who">Sample scavenger</p>',
            '<p>' . $this->line('walk_in') . '</p>',
            // The captured piece, with Dutch's line for it and its side's card line.
            'Captured piece</h2><span class="badge badge--loot">Today only</span>',
            '<span class="label">Sample scavenger</span> Placeholder new stock line.',
            'Sample gear (insurgent-jacket)',
            '<span class="badge badge--loot">Iran&#039;s cells</span>',
            'Placeholder drop card line.',
            '<span class="sr-only">Price: </span>400 supplies',
            'One a day. A new one at 0400 EST.',
            // Dutch's own, with prices.
            'Sample gear (farm-shotgun)',
            '<span class="sr-only">Price: </span>100 supplies',
            'Sample gear (red-dot-sight)',
            '<span class="sr-only">Price: </span>50 supplies',
            '<input type="hidden" name="id" value="farm-shotgun">',
            '<input type="hidden" name="price" value="100">',
            '<input type="hidden" name="carried" value="50">',
            '<input type="hidden" name="day" value="2026-12-03">',
            'Into your pack',
            'You wear it now',
            // What needs a higher level, with Dutch's line for it, and no buttons.
            '<span class="label">Sample scavenger</span> Placeholder level locked line.',
            '<span class="ware__name">Sample gear (deer-rifle)</span> <span class="ware__do badge">Level 3</span> '
                . '<span class="ware__adds readout">+8 Attack</span> <span class="ware__price">250 supplies</span>',
            'Further off: 13',
            // The pack.
            'Sell from your pack</h2><span class="readout">0/10<span class="sr-only"> items</span></span>',
            'Your pack is empty. Dutch buys only what is in your pack, never what you wear.',
        ] as $expected) {
            self::assertStringContainsString($expected, $page->body);
        }
        self::assertStringNotContainsString('<input type="hidden" name="id" value="deer-rifle">', $page->body, 'No buying above your level.');
        self::assertStringNotContainsString('to others', $page->body, 'Only a mechanic sees two prices.');
        self::assertStringNotContainsString('You know engines', $page->body);
        // Short of 400, the captured piece's buttons still post, so Dutch can say so.
        self::assertStringContainsString('<span>Buy</span><span class="btn__note">Not enough supplies</span>', $page->body);
    }

    public function testLoggedOutGoesToTheLoginPage(): void
    {
        $browser = $this->browser();

        $this->assertRedirect('/login', $browser->get('/shop'));
        $this->assertRedirect('/login', $browser->post('/shop/buy', ['id' => 'farm-shotgun', 'price' => '100', 'carried' => '50', 'stashed' => '0', 'pack' => '0', 'worn' => '0', 'day' => '2026-12-03', 'wear' => '0']));
        $this->assertRedirect('/login', $browser->post('/shop/sell', ['item' => '1', 'id' => 'farm-shotgun', 'carried' => '50']));
    }

    public function testAMechanicHasTheirOwnWelcomeAndBetterTradesBothWays(): void
    {
        $browser = $this->loggedIn(admin: true, background: Background::Mechanic);
        $this->give($browser, 'makarov-pm');

        $page = $browser->get('/shop')->body;
        foreach ([
            '<p>Placeholder mechanic walk in line.</p>',
            'You know engines and Dutch knows it: you pay 10% less, and he pays you 10% more.',
            '<span class="sr-only">Price: </span>90 supplies (100 to others)',
            '<span class="sr-only">Price: </span>360 supplies (400 to others)',
            '<input type="hidden" name="price" value="90">',
            '<span class="ware__price">Dutch pays 33 supplies (30 to others)</span>',
        ] as $expected) {
            self::assertStringContainsString($expected, $page);
        }
        self::assertStringNotContainsString($this->line('walk_in'), $page);

        $this->assertRedirect('/shop', $browser->post('/shop/sell', ['item' => (string) $this->packed('makarov-pm')->id, 'id' => 'makarov-pm', 'carried' => '50']));
        self::assertStringContainsString('Sold: Sample gear (makarov-pm). Dutch paid 33 supplies, into what you carry.', $browser->get('/shop')->body);
        self::assertSame(83, $this->state()->supplies);
    }

    public function testTheArrowsSayWhatIsBetterAndWhatIsWorse(): void
    {
        $browser = $this->loggedIn(admin: true);
        $this->tool($browser, 'level', '3');
        $this->tool($browser, 'supplies', '450');
        $this->buy($browser, 'deer-rifle', 250, wear: true);

        $page = $browser->get('/shop')->body;

        // The shotgun, in the older stock now: 1 less Attack than the rifle worn.
        self::assertStringContainsString('<summary>Older stock: 1</summary>', $page);
        self::assertStringContainsString(
            '<td class="readout text-threat"><span class="change-arrow" aria-hidden="true">↓</span> -1<span class="sr-only">, worse</span></td>',
            $page,
        );
        // The riding jacket: 1 more Defense than the coat, so Buy and wear it leads.
        self::assertStringContainsString(
            '<td class="readout text-player"><span class="change-arrow" aria-hidden="true">↑</span> +1<span class="sr-only">, better</span></td>',
            $page,
        );
        self::assertStringContainsString('<button class="btn btn--compact btn--primary" type="submit"><span class="btn__label"><span>Buy and wear it</span>', $page);
        // The rifle worn changes nothing.
        self::assertStringContainsString('<td class="readout text-muted">No change</td>', $page);
    }

    public function testABuySaysWhatItCostAndWhereThePaymentCameFrom(): void
    {
        $browser = $this->loggedIn(admin: true);
        $this->tool($browser, 'level', '3');
        $this->tool($browser, 'stashed', '300');

        $this->buy($browser, 'deer-rifle', 250);
        $page = $browser->get('/shop')->body;
        self::assertStringContainsString('Bought: Sample gear (deer-rifle), for 250 supplies: 50 from what you carry, then 200 from your stash. Into your pack.', $page);
        self::assertStringContainsString('<p>Placeholder buy line (250).</p>', $page, "Dutch's line, with what it cost.");
        self::assertStringContainsString('<span class="ware__price">Dutch pays 75 supplies</span>', $page, 'In the pack, to sell.');
        self::assertSame([0, 100], [$this->state()->supplies, $this->state()->stashed]);

        // Worn, with what came off.
        $this->buy($browser, 'canvas-work-coat', 100, wear: true);
        $page = $browser->get('/shop')->body;
        self::assertStringContainsString('Bought: Sample gear (canvas-work-coat), for 100 supplies: all from your stash. You wear it now. Into your pack: Sample gear (canvas-work-coat).', $page);
        self::assertSame(['canvas-work-coat', 'deer-rifle'], self::itemIds($this->state()->inventory->pack));

        // A reload shows Dutch's welcome again, not the answer.
        self::assertStringContainsString('<p>' . $this->line('walk_in') . '</p>', $browser->get('/shop')->body);
    }

    public function testDutchAnswersABuyHeTurnsDown(): void
    {
        $browser = $this->loggedIn(admin: true);

        // Short: the captured piece costs 400, and the player has 50.
        $this->buy($browser, 'insurgent-jacket', 400);
        $page = $browser->get('/shop')->body;
        self::assertStringContainsString('Not enough supplies, carried and stashed together.', $page);
        self::assertStringContainsString('<p>Placeholder cannot afford line (400).</p>', $page);

        // Above the player's level: a form for it, as from a page shown before a level was lost.
        $this->buy($browser, 'deer-rifle', 250);
        $page = $browser->get('/shop')->body;
        self::assertStringContainsString('Your level is too low for that.', $page);
        self::assertMatchesRegularExpression('#<p class="label says__who">Sample scavenger</p>\s*</div>\s*<div class="panel__body says__body">\s*<img [^>]*>\s*<div class="says__words">\s*<p>Placeholder level locked line\.</p>#', $page, 'In his own panel, not only over Later.');

        // A full pack.
        foreach (range(1, 10) as $item) {
            $this->give($browser, 'makarov-pm');
        }
        $page = $browser->get('/shop')->body;
        self::assertStringContainsString('<span>Buy</span><span class="btn__note">Pack is full</span>', $page);
        $this->buy($browser, 'red-dot-sight', 50);
        $page = $browser->get('/shop')->body;
        self::assertStringContainsString('Your pack is full: 10 of 10. Sell or leave something to make room.', $page);
        self::assertStringContainsString('<p>Placeholder pack full line.</p>', $page);

        self::assertSame([50, 0], [$this->state()->supplies, $this->state()->stashed], 'Nothing paid.');
        self::assertSame(10, $this->state()->inventory->packCount());
    }

    public function testASaleSaysWhatDutchPaid(): void
    {
        $browser = $this->loggedIn(admin: true);
        $this->give($browser, 'makarov-pm');
        $pistol = $this->packed('makarov-pm');

        $page = $browser->get('/shop')->body;
        self::assertStringContainsString('<span class="ware__name">Sample gear (makarov-pm)</span>', $page);
        self::assertStringContainsString('<input type="hidden" name="item" value="' . $pistol->id . '">', $page);
        self::assertStringContainsString('<span class="ware__price">Dutch pays 30 supplies</span>', $page);
        self::assertStringNotContainsString('<input type="hidden" name="id" value="farm-shotgun">' . "\n" . '    <input type="hidden" name="carried"', $page, 'Nothing worn is for sale.');

        $this->assertRedirect('/shop', $browser->post('/shop/sell', ['item' => (string) $pistol->id, 'id' => 'makarov-pm', 'carried' => '50']));
        $page = $browser->get('/shop')->body;
        self::assertStringContainsString('Sold: Sample gear (makarov-pm). Dutch paid 30 supplies, into what you carry.', $page);
        self::assertStringContainsString('<p>Placeholder sell line (30).</p>', $page);
        self::assertStringContainsString('Your pack is empty.', $page);
        self::assertSame(80, $this->state()->supplies);

        // The same form again buys and sells nothing, and says so.
        $this->assertRedirect('/shop', $browser->post('/shop/sell', ['item' => (string) $pistol->id, 'id' => 'makarov-pm', 'carried' => '50']));
        self::assertStringContainsString("That page was out of date: that item isn&#039;t in your pack now. Nothing was sold. Here is the shop now.", $browser->get('/shop')->body);
        self::assertSame(80, $this->state()->supplies);
    }

    public function testADoubleTapBuysOnceAndTheFirstTapsWordsStay(): void
    {
        $browser = $this->loggedIn(admin: true);
        $form = $this->buyFields('red-dot-sight', 50);

        $this->assertRedirect('/shop', $browser->post('/shop/buy', $form));
        $this->assertRedirect('/shop', $browser->post('/shop/buy', $form));
        $page = $browser->get('/shop')->body;

        self::assertStringContainsString('Bought: Sample gear (red-dot-sight), for 50 supplies: all from what you carry. Into your pack.', $page);
        self::assertStringContainsString('<p>Placeholder buy line (50).</p>', $page);
        self::assertStringNotContainsString('That page was out of date', $page);
        self::assertSame(0, $this->state()->supplies, 'Paid once.');
        self::assertSame(['red-dot-sight'], self::itemIds($this->state()->inventory->pack));

        // Later, the same old form says the page was out of date.
        $this->assertRedirect('/shop', $browser->post('/shop/buy', $form));
        self::assertStringContainsString(
            'That page was out of date: your supplies or gear had changed. Nothing was bought or sold. Here is the shop now.',
            $browser->get('/shop')->body,
        );
        self::assertSame(1, $this->state()->inventory->packCount());
    }

    public function testTheCapturedPieceSellsOnceADayAndChangesAt0400(): void
    {
        $browser = $this->loggedIn(admin: true);
        $this->tool($browser, 'supplies', '350');

        $this->buy($browser, 'insurgent-jacket', 400);
        $page = $browser->get('/shop')->body;
        self::assertStringContainsString('Bought: Sample gear (insurgent-jacket), for 400 supplies: all from what you carry. Into your pack.', $page);
        self::assertStringContainsString('You bought today&#039;s. A new one at 0400 EST.', $page);
        self::assertStringContainsString('<button class="btn btn--compact" type="button" aria-disabled="true"><span class="btn__label"><span>Buy</span><span class="btn__note">Bought today</span>', $page);
        self::assertStringContainsString('<span class="ware__price">Dutch pays 30 supplies</span>', $page, 'It sells for what its tier does.');

        // 0400: a new piece, and a new day to buy it.
        $this->now = new \DateTimeImmutable('2026-12-04 09:00:00', new \DateTimeZone('UTC'));
        $this->tool($browser, 'supplies', '400');
        $page = $browser->get('/shop')->body;
        self::assertStringContainsString('Sample gear (makarov-pm)', $page);
        self::assertStringContainsString('<span class="badge badge--loot">Russia</span>', $page);
        self::assertStringContainsString('One a day. A new one at 0400 EST.', $page);
        self::assertStringContainsString('<input type="hidden" name="day" value="2026-12-04">', $page);

        // Yesterday's form.
        $this->buy($browser, 'insurgent-jacket', 400, day: '2026-12-03');
        self::assertStringContainsString('That captured piece is gone. Dutch puts out a new one every day at 0400. Here is today&#039;s.', $browser->get('/shop')->body);
        self::assertSame(['insurgent-jacket'], self::itemIds($this->state()->inventory->pack));
    }

    public function testTheShopWaitsWhileAFightIsOpen(): void
    {
        $browser = $this->loggedIn(admin: true);
        $this->give($browser, 'makarov-pm');
        $this->dice->then(100, self::RIFLEMAN_ON_PATROL, 1, 0, self::SEED);
        $this->assertRedirect('/patrol', $browser->post('/patrol', ['risk' => 'patrol', 'patrol' => '0']));

        $page = $browser->get('/shop')->body;
        self::assertStringContainsString('Finish your fight first.', $page);
        self::assertStringContainsString('<span>Buy</span><span class="btn__note">Fight in progress</span>', $page);
        self::assertStringNotContainsString('action="/shop/buy"', $page);
        self::assertStringNotContainsString('action="/shop/sell"', $page);

        $this->buy($browser, 'red-dot-sight', 50);
        self::assertStringContainsString('Finish your fight first.', $browser->get('/shop')->body);
        self::assertSame(50, $this->state()->supplies);
        self::assertSame(['makarov-pm'], self::itemIds($this->state()->inventory->pack));
    }

    // Helpers -------------------------------------------------------------------------------------

    /**
     * Post a buy as the shop page would show it now, with the supplies, the pack and what is worn
     * as they stand. $day is the game day the page was shown on.
     */
    private function buy(Browser $browser, string $itemId, int $price, bool $wear = false, ?string $day = null): void
    {
        $this->assertRedirect('/shop', $browser->post('/shop/buy', $this->buyFields($itemId, $price, $wear, $day)));
    }

    /**
     * A buy form's fields as the shop page would show them now.
     *
     * @return array<string, string>
     */
    private function buyFields(string $itemId, int $price, bool $wear = false, ?string $day = null): array
    {
        $state = $this->state();
        $item = $this->states()->armory()->find($itemId);
        self::assertNotNull($item);

        return [
            'id' => $itemId,
            'price' => (string) $price,
            'carried' => (string) $state->supplies,
            'stashed' => (string) $state->stashed,
            'pack' => (string) $state->inventory->packCount(),
            'worn' => (string) ($state->inventory->worn($item->slot)->id ?? 0),
            'day' => $day ?? $state->gameDay,
            'wear' => $wear ? '1' : '0',
        ];
    }

    private function tool(Browser $browser, string $tool, string $value): void
    {
        $this->assertRedirect('/dev/tools', $browser->post('/dev/tools', ['tool' => $tool, 'value' => $value]));
    }

    private function give(Browser $browser, string $itemId): void
    {
        $this->tool($browser, 'give', $itemId);
    }

    /**
     * Dutch's line for the day from one of his lists, in the sample content.
     */
    private function line(string $key): string
    {
        return DailyLine::pick((new ContentLoader(self::SAMPLE))->dialogueLines('dutch', $key), '2026-12-03', 'dutch:' . $key);
    }

    /**
     * The newest pack item with this id.
     */
    private function packed(string $itemId): OwnedItem
    {
        $found = null;
        foreach ($this->state()->inventory->pack as $owned) {
            if ($owned->item->id === $itemId) {
                $found = $owned;
            }
        }
        self::assertNotNull($found);

        return $found;
    }

    /**
     * @param list<OwnedItem> $items
     * @return list<string>
     */
    private static function itemIds(array $items): array
    {
        return array_map(static fn (OwnedItem $owned): string => $owned->item->id, $items);
    }

    /**
     * A browser logged in as a new player, a nurse unless a test asks for another background.
     */
    private function loggedIn(bool $admin = false, Background $background = Background::Nurse): Browser
    {
        $this->makePlayer(background: $background);
        if ($admin) {
            self::assertTrue($this->players()->setAdmin('ash@example.com', true));
        }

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
            null,
            $this->dice,
        ));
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

    private function assertRedirect(string $location, Response $response): void
    {
        self::assertContains($response->status, [302, 303], $response->body);
        self::assertSame($location, $response->header('Location'));
    }
}
