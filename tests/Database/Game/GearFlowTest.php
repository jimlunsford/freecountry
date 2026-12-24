<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Game;

use FreeCountry\App;
use FreeCountry\Balance\Balance;
use FreeCountry\Config\ConfigLoader;
use FreeCountry\Game\Catalog;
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
 * The gear screens, the drop on the result screen and the gear dev tools, through whole requests,
 * with the sample content and scripted dice. The test clock starts at 1000 EST on Dec 3, 2026.
 *
 * A new player wears the farm shotgun (+7 Attack) and the canvas work coat (+3 Defense): Attack 12
 * and Defense 6 at level 1, from a base of 5 and 3. Fights here are with the motor rifleman, as in
 * PatrolFlowTest.
 */
final class GearFlowTest extends AccountTestCase
{
    private const SEED = 4242;

    /** The rifleman's place in the Patrol role weights: after 22 for scouts. */
    private const RIFLEMAN_ON_PATROL = 23;

    private ScriptedDice $dice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dice = new ScriptedDice();
    }

    public function testTheGearScreenShowsWhoYouAreYourStatsYourGearAndYourRecord(): void
    {
        $page = $this->loggedIn()->get('/gear');

        self::assertSame(200, $page->status);
        foreach ([
            '<h1 class="scr__title">Gear</h1>',
            'href="/gear" aria-current="page"',
            'portrait-player-mechanic.svg',
            'alt="Your portrait: Ash, mechanic."',
            'Who you are',
            '<p class="me__name">Ash <span class="you__background">Mechanic</span></p>',
            '<dt class="haul__what">Health</dt><dd class="readout text-player">100/100</dd><dd class="stat3__note">100 base, +0 gear</dd>',
            '<dt class="haul__what">Attack</dt><dd class="readout">12</dd><dd class="stat3__note">5 base, +7 gear</dd>',
            '<dt class="haul__what">Defense</dt><dd class="readout">6</dd><dd class="stat3__note">3 base, +3 gear</dd>',
            'Equipped',
            'Sample gear (farm-shotgun)',
            'Placeholder card line.',
            '+7 Attack',
            'Sample gear (canvas-work-coat)',
            '+3 Defense',
            'No kit',
            'Nothing in your pack for it',
            '0/10<span class="sr-only"> items</span>',
            'Your pack is empty. Gear you pack goes here.',
            '<dt class="haul__what">Fights won</dt><dd class="readout">0</dd>',
        ] as $expected) {
            self::assertStringContainsString($expected, $page->body);
        }
        self::assertStringNotContainsString('href="/gear/swap', $page->body, 'Nothing to swap in yet.');
    }

    public function testLoggedOutGoesToTheLoginPage(): void
    {
        $browser = $this->browser();

        foreach (['/gear', '/gear/swap?slot=weapon', '/gear/leave?item=1'] as $path) {
            $this->assertRedirect('/login', $browser->get($path));
        }
        $this->assertRedirect('/login', $browser->post('/gear/wear', ['item' => '1', 'id' => 'farm-shotgun', 'worn' => '0']));
        $this->assertRedirect('/login', $browser->post('/gear/drop', ['patrol' => '1', 'id' => 'makarov-pm', 'worn' => '0', 'take' => 'pack']));
    }

    public function testASwapShowsWhatChangesAsNumbersThenWearsTheItem(): void
    {
        $browser = $this->loggedIn(admin: true);
        $this->give($browser, 'makarov-pm');
        $pistol = $this->packed('makarov-pm');
        $shotgun = $this->worn(Slot::Weapon);

        $gear = $browser->get('/gear')->body;
        self::assertStringContainsString('<a class="btn btn--compact" href="/gear/swap?slot=weapon">', $gear);
        self::assertStringContainsString('1 in your pack', $gear);
        self::assertStringContainsString('<span class="badge badge--loot">Russia</span>', $gear, "A drop's side.");
        self::assertStringContainsString('href="/gear/leave?item=' . $pistol->id . '"', $gear);

        $swap = $browser->get('/gear/swap?slot=weapon')->body;
        foreach ([
            '<h1 class="scr__title scr__title--m">Swap weapon</h1>',
            'Wearing now',
            'From your pack',
            'If you wear it',
            '<th scope="row">Attack</th>',
            '<td class="readout">12</td>',
            '<td class="readout">13</td>',
            '<td class="readout text-player"><span class="change-arrow" aria-hidden="true">↑</span> +1<span class="sr-only">, better</span></td>',
            'action="/gear/wear"',
            '<input type="hidden" name="item" value="' . $pistol->id . '">',
            '<input type="hidden" name="id" value="makarov-pm">',
            '<input type="hidden" name="worn" value="' . $shotgun->id . '">',
            'What you wear now goes in your pack',
        ] as $expected) {
            self::assertStringContainsString($expected, $swap);
        }

        $this->assertRedirect('/gear', $browser->post('/gear/wear', ['item' => (string) $pistol->id, 'id' => 'makarov-pm', 'worn' => (string) $shotgun->id]));
        $after = $browser->get('/gear')->body;
        self::assertStringContainsString('Now wearing: Sample gear (makarov-pm). Into your pack: Sample gear (farm-shotgun).', $after);
        self::assertStringContainsString('<dt class="haul__what">Attack</dt><dd class="readout">13</dd><dd class="stat3__note">5 base, +8 gear</dd>', $after);
        self::assertSame('makarov-pm', $this->worn(Slot::Weapon)->item->id);

        // The same form again, as from a double tap or a reload.
        $this->assertRedirect('/gear', $browser->post('/gear/wear', ['item' => (string) $pistol->id, 'id' => 'makarov-pm', 'worn' => (string) $shotgun->id]));
        self::assertStringContainsString('That page was out of date: your gear had changed. Nothing moved. Here is where it stands.', $browser->get('/gear')->body);
        self::assertSame('makarov-pm', $this->worn(Slot::Weapon)->item->id);
        self::assertSame(['farm-shotgun'], self::itemIds($this->state()->inventory->pack));
    }

    public function testAKitSwapShowsTheMoveItChanges(): void
    {
        $browser = $this->loggedIn(admin: true);
        $this->give($browser, 'first-aid-kit');

        $swap = $browser->get('/gear/swap?slot=kit')->body;
        self::assertStringContainsString('<h1 class="scr__title">Wear kit</h1>', $swap);
        self::assertStringContainsString('No kit.', $swap);
        self::assertStringContainsString('Bandage +1% of full health', $swap);
        self::assertStringContainsString('<th scope="row">Bandage heals</th>', $swap);
        self::assertStringContainsString('<td class="readout">15 health</td>', $swap);
        self::assertStringContainsString('<td class="readout">16 health</td>', $swap);
        self::assertStringNotContainsString('What you wear now goes in your pack', $swap, 'Nothing worn in the slot.');

        $kit = $this->packed('first-aid-kit');
        $this->assertRedirect('/gear', $browser->post('/gear/wear', ['item' => (string) $kit->id, 'id' => 'first-aid-kit', 'worn' => '0']));
        $gear = $browser->get('/gear')->body;
        self::assertStringContainsString('Now wearing: Sample gear (first-aid-kit).', $gear);
        self::assertStringNotContainsString('Into your pack:', $gear, 'Nothing came off.');
        self::assertStringNotContainsString('No kit', $gear);
        self::assertStringContainsString('action="/gear/take-off"', $gear, 'Kit can come off again.');
    }

    public function testWornKitComesOffIntoThePackWhenItHasRoom(): void
    {
        $browser = $this->loggedIn(admin: true);
        $this->give($browser, 'first-aid-kit');
        $kit = $this->packed('first-aid-kit');
        $this->assertRedirect('/gear', $browser->post('/gear/wear', ['item' => (string) $kit->id, 'id' => 'first-aid-kit', 'worn' => '0']));
        $fields = ['item' => (string) $kit->id, 'id' => 'first-aid-kit'];

        $this->assertRedirect('/gear', $browser->post('/gear/take-off', $fields));
        $gear = $browser->get('/gear')->body;
        self::assertStringContainsString('Took off: Sample gear (first-aid-kit). Your pack holds 1 of 10.', $gear);
        self::assertStringContainsString('No kit', $gear);
        self::assertStringNotContainsString('action="/gear/take-off"', $gear, 'Nothing worn to take off.');
        self::assertNull($this->state()->inventory->worn(Slot::Kit));
        self::assertSame(['first-aid-kit'], self::itemIds($this->state()->inventory->pack), 'The same row, in the pack now.');

        // The same form again, as from a double tap or a reload.
        $this->assertRedirect('/gear', $browser->post('/gear/take-off', $fields));
        self::assertStringContainsString('That page was out of date: your gear had changed. Nothing moved. Here is where it stands.', $browser->get('/gear')->body);
        self::assertSame(['first-aid-kit'], self::itemIds($this->state()->inventory->pack));

        // Worn again with a full pack, it stays on, and the button says why.
        $this->assertRedirect('/gear', $browser->post('/gear/wear', $fields + ['worn' => '0']));
        for ($i = 0; $i < 10; $i++) {
            $this->give($browser, 'makarov-pm');
        }
        $full = $browser->get('/gear')->body;
        self::assertStringNotContainsString('action="/gear/take-off"', $full);
        self::assertStringContainsString('<button class="btn btn--compact" type="button" aria-disabled="true"><span class="btn__label"><span>Take off</span><span class="btn__note">Pack is full</span></span></button>', $full);
        $this->assertRedirect('/gear', $browser->post('/gear/take-off', $fields));
        self::assertStringContainsString('Your pack is full: 10 of 10. Leave something to make room.', $browser->get('/gear')->body);
        self::assertSame('first-aid-kit', $this->worn(Slot::Kit)->item->id);

        $this->assertRedirect('/login', $this->browser()->post('/gear/take-off', $fields));
    }

    public function testAnItemAboveYourLevelCannotBeWorn(): void
    {
        $browser = $this->loggedIn(admin: true);
        $this->give($browser, 'pkm');
        $rifle = $this->packed('pkm');

        self::assertStringContainsString('Level 9 needed', $browser->get('/gear')->body);
        $swap = $browser->get('/gear/swap?slot=weapon')->body;
        self::assertStringContainsString('Level 9 needed', $swap);
        self::assertStringNotContainsString('action="/gear/wear"', $swap);

        $this->assertRedirect('/gear', $browser->post('/gear/wear', ['item' => (string) $rifle->id, 'id' => 'pkm', 'worn' => (string) $this->worn(Slot::Weapon)->id]));
        self::assertStringContainsString('Your level is too low to wear that.', $browser->get('/gear')->body);
        self::assertSame('farm-shotgun', $this->worn(Slot::Weapon)->item->id);
    }

    public function testLeavingAPackItemAsksFirst(): void
    {
        $browser = $this->loggedIn(admin: true);
        $this->give($browser, 'gorka-suit');
        $vest = $this->packed('gorka-suit');

        $confirm = $browser->get('/gear/leave?item=' . $vest->id);
        self::assertSame(200, $confirm->status);
        foreach ([
            'Sample gear (gorka-suit)',
            'Gear you leave behind is gone for good.',
            '<a class="btn scr__lead btn--primary" href="/gear">',
            'Keep it',
            'action="/gear/leave"',
            '<input type="hidden" name="item" value="' . $vest->id . '">',
            '<input type="hidden" name="id" value="gorka-suit">',
            '<input type="hidden" name="back" value="gear">',
            'Leave it behind',
            'Your pack: 0 of 10 after',
        ] as $expected) {
            self::assertStringContainsString($expected, $confirm->body);
        }
        self::assertSame(['gorka-suit'], self::itemIds($this->state()->inventory->pack), 'Nothing left yet.');

        $this->assertRedirect('/gear', $browser->post('/gear/leave', ['item' => (string) $vest->id, 'id' => 'gorka-suit', 'back' => 'gear']));
        self::assertStringContainsString('Left behind: Sample gear (gorka-suit). Your pack holds 0 of 10.', $browser->get('/gear')->body);
        self::assertSame([], $this->state()->inventory->pack);

        // Again, from a second tab: the item is gone.
        $this->assertRedirect('/gear', $browser->get('/gear/leave?item=' . $vest->id));
        self::assertStringContainsString('That page was out of date: your gear had changed.', $browser->get('/gear')->body);
        $this->assertRedirect('/gear', $browser->post('/gear/leave', ['item' => (string) $vest->id, 'id' => 'gorka-suit', 'back' => 'gear']));
        self::assertStringContainsString('That page was out of date: your gear had changed.', $browser->get('/gear')->body);
    }

    public function testWornGearHasNoLeaveButtonAndCannotBeLeft(): void
    {
        $browser = $this->loggedIn();
        $shotgun = $this->worn(Slot::Weapon);

        self::assertStringNotContainsString('/gear/leave', $browser->get('/gear')->body);
        $this->assertRedirect('/gear', $browser->get('/gear/leave?item=' . $shotgun->id));
        $this->assertRedirect('/gear', $browser->post('/gear/leave', ['item' => (string) $shotgun->id, 'id' => 'farm-shotgun', 'back' => 'gear']));
        self::assertSame('farm-shotgun', $this->worn(Slot::Weapon)->item->id);
    }

    public function testGearWaitsWhileAFightIsOpen(): void
    {
        $browser = $this->loggedIn(admin: true);
        $this->give($browser, 'makarov-pm');
        $this->startFight($browser);

        $gear = $browser->get('/gear')->body;
        self::assertStringContainsString('Finish your fight first.', $gear);
        self::assertStringContainsString('Fight in progress', $gear);
        self::assertStringNotContainsString('href="/gear/swap', $gear);
        self::assertStringNotContainsString('href="/gear/leave', $gear);

        $pistol = $this->packed('makarov-pm');
        $this->assertRedirect('/gear', $browser->post('/gear/wear', ['item' => (string) $pistol->id, 'id' => 'makarov-pm', 'worn' => (string) $this->worn(Slot::Weapon)->id]));
        self::assertStringContainsString('Finish your fight first.', $browser->get('/gear')->body);
        self::assertSame('farm-shotgun', $this->worn(Slot::Weapon)->item->id);
    }

    public function testAWinsDropShowsOnTheResultScreenAndCanBeWorn(): void
    {
        $browser = $this->loggedIn();
        $this->startFight($browser);
        // The win, then 1 in 55 drops, and 0 picks a weapon: Russia's tier 1 weapon.
        $this->win($browser, 1, 0);

        $result = $browser->get('/patrol/result')->body;
        foreach ([
            'You won',
            '<h2 class="label" id="drop-title">Drop</h2>',
            '<span class="badge badge--loot">New</span>',
            'Sample gear (makarov-pm)',
            'Placeholder drop card line.',
            '+8 Attack',
            '<span class="badge">Level 1</span>',
            '<span class="badge badge--loot">Russia</span>',
            'If you wear it',
            '<td class="readout text-player"><span class="change-arrow" aria-hidden="true">↑</span> +1<span class="sr-only">, better</span></td>',
            'action="/gear/drop"',
            '<input type="hidden" name="take" value="wear">',
            '<input type="hidden" name="take" value="pack">',
            '<input type="hidden" name="take" value="leave">',
            'Wear it',
            'Pack it',
            'Leave it',
            'Gone for good',
        ] as $expected) {
            self::assertStringContainsString($expected, $result);
        }

        $pick = $browser->get('/patrol')->body;
        self::assertStringContainsString('href="/patrol/result"', $pick, 'The pick screen sends the player to their drop.');
        self::assertStringContainsString('Your drop', $pick);

        $shotgun = $this->worn(Slot::Weapon);
        $this->assertRedirect('/patrol/result', $browser->post('/gear/drop', ['patrol' => '1', 'id' => 'makarov-pm', 'worn' => (string) $shotgun->id, 'take' => 'wear']));
        $after = $browser->get('/patrol/result')->body;
        self::assertStringContainsString('Now wearing: Sample gear (makarov-pm). Into your pack: Sample gear (farm-shotgun).', $after);
        self::assertStringContainsString('<span class="badge badge--loot">Worn</span>', $after);
        self::assertStringContainsString('You wear it now.', $after);
        self::assertStringNotContainsString('action="/gear/drop"', $after);
        self::assertSame('makarov-pm', $this->worn(Slot::Weapon)->item->id);

        // A double tap: the second form changes nothing and says nothing more.
        $this->assertRedirect('/patrol/result', $browser->post('/gear/drop', ['patrol' => '1', 'id' => 'makarov-pm', 'worn' => (string) $shotgun->id, 'take' => 'wear']));
        self::assertStringContainsString('That page was out of date: the drop was already taken care of.', $browser->get('/patrol/result')->body);
        self::assertCount(1, $this->state()->inventory->pack);
        self::assertSame(1, $this->state()->fightsWon);
    }

    public function testADropCanBePackedOrLeft(): void
    {
        $browser = $this->loggedIn();
        $this->startFight($browser);
        $this->win($browser, 1, 1);

        $this->assertRedirect('/patrol/result', $browser->post('/gear/drop', ['patrol' => '1', 'id' => 'gorka-suit', 'worn' => '0', 'take' => 'pack']));
        $result = $browser->get('/patrol/result')->body;
        self::assertStringContainsString('Into your pack: Sample gear (gorka-suit). It holds 1 of 10.', $result);
        self::assertStringContainsString('It is in your pack.', $result);
        self::assertSame(['gorka-suit'], self::itemIds($this->state()->inventory->pack));

        // A new patrol can start now.
        $this->startFight($browser, 1);
        $this->win($browser, 1, 1);
        $this->assertRedirect('/patrol/result', $browser->post('/gear/drop', ['patrol' => '2', 'id' => 'gorka-suit', 'worn' => '0', 'take' => 'leave']));
        $left = $browser->get('/patrol/result')->body;
        self::assertStringContainsString('Left behind: Sample gear (gorka-suit).', $left);
        self::assertStringContainsString('You left it behind.', $left);
        self::assertSame(['gorka-suit'], self::itemIds($this->state()->inventory->pack), 'Only the first one.');
    }

    public function testWithAFullPackTheResultScreenSaysSoAndOffersToMakeRoom(): void
    {
        $browser = $this->loggedIn(admin: true);
        foreach (range(1, 10) as $item) {
            $this->give($browser, 'makarov-pm');
        }
        $this->startFight($browser);
        $this->win($browser, 1, 1);

        $result = $browser->get('/patrol/result')->body;
        $first = $this->state()->inventory->pack[0];
        foreach ([
            'Your pack is full: 10 of 10. Leave something to make room.',
            '<ul class="make-room" aria-label="Your pack">',
            'href="/gear/leave?item=' . $first->id . '&amp;back=result"',
            'Pack is full',
            '<input type="hidden" name="take" value="leave">',
        ] as $expected) {
            self::assertStringContainsString($expected, $result);
        }
        self::assertStringNotContainsString('<input type="hidden" name="take" value="pack">', $result, 'No packing it.');
        self::assertStringNotContainsString('<input type="hidden" name="take" value="wear">', $result, 'Nor wearing it: the coat would need room.');
        self::assertSame(10, substr_count($result, 'class="make-room__item"'));

        // A form for packing anyway, as from a page shown before the pack filled up.
        $this->assertRedirect('/patrol/result', $browser->post('/gear/drop', ['patrol' => '1', 'id' => 'gorka-suit', 'worn' => '0', 'take' => 'pack']));
        self::assertStringContainsString('Your pack is full: 10 of 10. Leave something to make room.', $browser->get('/patrol/result')->body);
        self::assertTrue($this->patrolWaits(), 'Nothing lost.');

        // Leave one from the pack, with a confirm, and come back to the drop.
        $confirm = $browser->get('/gear/leave?item=' . $first->id . '&back=result');
        self::assertSame(200, $confirm->status);
        self::assertStringContainsString('href="/patrol" aria-current="page"', $confirm->body, 'Still on the Patrol tab.');
        self::assertStringContainsString('<a class="btn scr__lead btn--primary" href="/patrol/result">', $confirm->body);
        self::assertStringContainsString('<input type="hidden" name="back" value="result">', $confirm->body);
        $this->assertRedirect('/patrol/result', $browser->post('/gear/leave', ['item' => (string) $first->id, 'id' => 'makarov-pm', 'back' => 'result']));

        $room = $browser->get('/patrol/result')->body;
        self::assertStringContainsString('Left behind: Sample gear (makarov-pm). Your pack holds 9 of 10.', $room);
        self::assertStringNotContainsString('make-room', $room);
        self::assertStringContainsString('<input type="hidden" name="take" value="pack">', $room);

        $this->assertRedirect('/patrol/result', $browser->post('/gear/drop', ['patrol' => '1', 'id' => 'gorka-suit', 'worn' => '0', 'take' => 'pack']));
        self::assertSame(10, $this->state()->inventory->packCount());
        self::assertFalse($this->patrolWaits());
    }

    public function testTheGearDevToolsWork(): void
    {
        $browser = $this->loggedIn(admin: true);

        $tools = $browser->get('/dev/tools')->body;
        foreach ([
            '<dt class="label">Weapon</dt><dd class="readout">farm-shotgun, level 1</dd>',
            '<dt class="label">Kit</dt><dd class="readout">None</dd>',
            '<dt class="label">Next win drops</dt><dd class="readout">By chance</dd>',
            'Give yourself an item',
            '<option value="combat-optic">',
            'Make your next win drop gear',
            'Empty your pack',
        ] as $expected) {
            self::assertStringContainsString($expected, $tools);
        }

        foreach ([
            [['tool' => 'give', 'value' => 'pkm'], 'Put Sample gear (pkm) in your pack. It holds 1 of 10.'],
            [['tool' => 'give', 'value' => 'laser-rifle'], 'No item has the id &quot;laser-rifle&quot;.'],
            [['tool' => 'drop-on'], "Your next win drops gear: from the beaten enemy&#039;s side, at your level&#039;s tier, a weapon or armor at even odds."],
            [['tool' => 'drop-off'], 'Your next win drops gear only by chance.'],
            [['tool' => 'empty-pack'], 'Left 1 item behind. Your pack is empty. What you wear stays.'],
            [['tool' => 'drop-on'], 'Your next win drops gear'],
        ] as [$fields, $message]) {
            $this->assertRedirect('/dev/tools', $browser->post('/dev/tools', $fields));
            self::assertStringContainsString($message, $browser->get('/dev/tools')->body, $fields['tool']);
        }

        self::assertTrue($this->state()->dropNextWin);
        self::assertStringContainsString('<dt class="label">Next win drops</dt><dd class="readout">Yes</dd>', $browser->get('/dev/tools')->body);

        // The next win drops without a roll for the chance: only the slot's.
        $this->startFight($browser);
        $this->win($browser, 1);
        self::assertStringContainsString('Sample gear (gorka-suit)', $browser->get('/patrol/result')->body);
        self::assertFalse($this->state()->dropNextWin);
        self::assertSame(6, substr_count($this->log(), 'Dev tool used'));
    }

    /**
     * Start a Patrol that runs into the motor rifleman. $serial is the patrol the page showed.
     */
    private function startFight(Browser $browser, int $serial = 0): void
    {
        $this->dice->then(100, self::RIFLEMAN_ON_PATROL, 1, 0, self::SEED);
        $this->assertRedirect('/patrol', $browser->post('/patrol', ['risk' => 'patrol', 'patrol' => (string) $serial]));
    }

    /**
     * Win the fight with Fight it out in three hits, then the drop's rolls.
     */
    private function win(Browser $browser, int ...$dropRolls): void
    {
        $serial = $this->db->fetchValue('SELECT MAX(serial) FROM patrols WHERE player_id = ?', [$this->playerId()]);
        self::assertIsInt($serial);
        $this->dice->then(1, 125, 90, 1, 125, 90, 1, 125, ...$dropRolls);
        $this->assertRedirect('/patrol/result', $browser->post('/patrol/move', ['patrol' => (string) $serial, 'round' => '0', 'move' => 'fight-it-out']));
        self::assertSame(0, $this->dice->left());
    }

    private function give(Browser $browser, string $itemId): void
    {
        $this->assertRedirect('/dev/tools', $browser->post('/dev/tools', ['tool' => 'give', 'value' => $itemId]));
    }

    private function patrolWaits(): bool
    {
        $row = $this->db->fetchValue('SELECT drop_status FROM patrols WHERE player_id = ? ORDER BY serial DESC LIMIT 1', [$this->playerId()]);

        return $row === 'waiting';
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

    private function worn(Slot $slot): OwnedItem
    {
        $worn = $this->state()->inventory->worn($slot);
        self::assertNotNull($worn);

        return $worn;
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
     * A browser logged in as a new player.
     */
    private function loggedIn(bool $admin = false): Browser
    {
        $this->makePlayer();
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
