<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Game;

use FreeCountry\Account\Background;
use FreeCountry\Balance\Balance;
use FreeCountry\Database\Row;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\GearItem;
use FreeCountry\Game\Gear\OwnedItem;
use FreeCountry\Game\Gear\PlayerGear;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\Patrol\DropStatus;
use FreeCountry\Game\Patrol\Patrol;
use FreeCountry\Game\Patrol\PatrolRules;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\Patrol\PatrolStatus;
use FreeCountry\Game\Patrol\Risk;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Game\Shop\Purchase;
use FreeCountry\Game\Shop\Sale;
use FreeCountry\Game\Shop\Shop;
use FreeCountry\Game\Shop\ShopRefusal;
use FreeCountry\Game\Shop\ShopRefused;
use FreeCountry\Game\Shop\ShopRules;
use FreeCountry\Tests\Support\AccountTestCase;
use FreeCountry\Tests\Support\ScriptedDice;

/**
 * Dutch's shop on the server: buying into the pack or worn, paying from carried supplies first and
 * then the stash, the level lock, a short player and a full pack, selling only from the pack, the
 * mechanic's better trades both ways, the captured piece, and forms that are resent, stale or from
 * a second tab. Prices come from config/balance.php and items from config/gear.php.
 *
 * The test clock starts at 2026-12-03 1000 Eastern. That game day's captured piece is the Iranian
 * cells' armor: the insurgent jacket at tier 1. On 2026-12-04 it is the Russians' weapon: the
 * Makarov at tier 1.
 */
final class ShopTest extends AccountTestCase
{
    private const SEED = 4242;

    /** A win's last roll is for a drop: 1 drops, and the next roll picks the slot. */
    private const DROPS = 1;

    private const NO_DROP = 2;

    /** The slot roll after a drop: 0 is a weapon. */
    private const WEAPON = 0;

    private ScriptedDice $dice;

    /** A nurse: no better trades, so Dutch's prices are the plain ones. */
    private int $playerId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dice = new ScriptedDice();
        $this->playerId = $this->makePlayer(background: Background::Nurse)->id;
    }

    // Buying ---------------------------------------------------------------------------------------

    public function testABuyGoesIntoThePack(): void
    {
        $this->states()->setLevel($this->playerId, 3, $this->now);
        $this->states()->addSupplies($this->playerId, 250, $this->now);

        $purchase = $this->buyForm('deer-rifle')();

        self::assertSame(['deer-rifle', 250, 250, 0, false, null], [
            $purchase->item->id, $purchase->cost, $purchase->fromCarried, $purchase->fromStash, $purchase->worn, $purchase->off,
        ]);
        $state = $this->state();
        self::assertSame([50, 0], $this->supplies());
        self::assertSame(['deer-rifle'], self::itemIds($state->inventory->pack));
        self::assertSame('farm-shotgun', $state->inventory->worn(Slot::Weapon)?->item->id, 'Into the pack: what is worn stays worn.');
        self::assertStringContainsString(
            'Shop buy {"player_id":' . $this->playerId . ',"level":3,"item":"deer-rifle","captured":false,"worn":false,"off":null,'
                . '"cost":250,"from_carried":250,"from_stash":0,"carried_now":50,"stashed_now":0}',
            $this->log(),
        );
    }

    public function testABuyWornPutsWhatWasWornInThePack(): void
    {
        $this->states()->setLevel($this->playerId, 3, $this->now);
        $this->states()->addSupplies($this->playerId, 500, $this->now);
        $shotgun = $this->worn(Slot::Weapon);
        $attack = $this->state()->stats->attack;

        $purchase = $this->buyForm('deer-rifle', wear: true)();

        self::assertTrue($purchase->worn);
        self::assertSame('farm-shotgun', $purchase->off?->id);
        $state = $this->state();
        self::assertSame('deer-rifle', $state->inventory->worn(Slot::Weapon)?->item->id);
        self::assertSame([$shotgun->id], self::ids($state->inventory->pack), 'What was worn went in the pack.');
        self::assertGreaterThan($attack, $state->stats->attack, 'Worn now: the Attack counts.');
        self::assertSame([300, 0], $this->supplies());
        self::assertStringContainsString('"item":"deer-rifle","captured":false,"worn":true,"off":"farm-shotgun","cost":250', $this->log());

        // Kit, with no kit on: nothing comes off.
        $scope = $this->buyForm('red-dot-sight', wear: true)();
        self::assertNull($scope->off);
        self::assertSame('red-dot-sight', $this->state()->inventory->worn(Slot::Kit)?->item->id);
        self::assertSame(1, $this->state()->inventory->packCount());
        self::assertSame([250, 0], $this->supplies());
    }

    public function testABuyPaysFromWhatIsCarriedFirstThenTheStash(): void
    {
        $this->states()->setLevel($this->playerId, 3, $this->now);
        $this->states()->setStashed($this->playerId, 300, $this->now);

        // 50 carried and 300 stashed: all 50 carried, then 200 from the stash.
        $split = $this->buyForm('deer-rifle')();
        self::assertSame([250, 50, 200], [$split->cost, $split->fromCarried, $split->fromStash]);
        self::assertSame([0, 100], $this->supplies());
        self::assertStringContainsString('"from_carried":50,"from_stash":200,"carried_now":0,"stashed_now":100', $this->log());

        // Nothing carried: all from the stash.
        $stash = $this->buyForm('red-dot-sight')();
        self::assertSame([50, 0, 50], [$stash->cost, $stash->fromCarried, $stash->fromStash]);
        self::assertSame([0, 50], $this->supplies());

        // Enough carried: the stash is untouched.
        $this->states()->addSupplies($this->playerId, 60, $this->now);
        $carried = $this->buyForm('walkie-talkie')();
        self::assertSame([50, 50, 0], [$carried->cost, $carried->fromCarried, $carried->fromStash]);
        self::assertSame([10, 50], $this->supplies());
    }

    public function testNothingAboveThePlayersLevelCanBeBought(): void
    {
        $this->states()->addSupplies($this->playerId, 1000, $this->now);
        $before = $this->everything();

        $this->assertRefused(ShopRefusal::AboveLevel, $this->buyForm('deer-rifle'));
        $this->assertRefused(ShopRefusal::AboveLevel, $this->buyForm('deer-rifle', wear: true));
        $this->assertRefused(ShopRefusal::AboveLevel, $this->buyForm('steel-insert'), 'Kit too: the first insert needs level 3.');
        self::assertSame($before, $this->everything());

        $offer = $this->shop()->offerFor($this->state(), $this->item('deer-rifle'));
        self::assertSame([ShopRefusal::AboveLevel, ShopRefusal::AboveLevel], [$offer->toPack, $offer->toWear]);
        self::assertSame('level_locked', ShopRefusal::AboveLevel->line(), 'Dutch answers it.');

        $this->states()->setLevel($this->playerId, 3, $this->now);
        self::assertSame('deer-rifle', $this->buyForm('deer-rifle')()->item->id, 'Level 3 can.');
    }

    public function testSuppliesCarriedAndStashedTogetherMustReachThePrice(): void
    {
        $this->states()->setLevel($this->playerId, 3, $this->now);
        $this->states()->setStashed($this->playerId, 199, $this->now);
        $before = $this->everything();

        // 50 carried and 199 stashed: one short of 250.
        $this->assertRefused(ShopRefusal::CantAfford, $this->buyForm('deer-rifle'));
        $this->assertRefused(ShopRefusal::CantAfford, $this->buyForm('deer-rifle', wear: true));
        self::assertSame($before, $this->everything());
        self::assertSame(ShopRefusal::CantAfford, $this->shop()->offerFor($this->state(), $this->item('deer-rifle'))->toPack);
        self::assertSame('cant_afford', ShopRefusal::CantAfford->line(), 'Dutch answers it.');

        // Exactly 250: every last supply.
        $this->states()->setStashed($this->playerId, 200, $this->now);
        self::assertNull($this->shop()->offerFor($this->state(), $this->item('deer-rifle'))->toPack);
        $this->buyForm('deer-rifle')();
        self::assertSame([0, 0], $this->supplies());
    }

    public function testAFullPackTurnsDownABuyThatNeedsRoom(): void
    {
        $this->states()->addSupplies($this->playerId, 1000, $this->now);
        foreach (range(1, 10) as $item) {
            $this->give('makarov-pm');
        }
        $before = $this->everything();

        $this->assertRefused(ShopRefusal::PackFull, $this->buyForm('red-dot-sight'), 'Into the pack.');
        $this->assertRefused(ShopRefusal::PackFull, $this->buyForm('farm-shotgun', wear: true), 'Worn: the shotgun worn now needs room.');
        self::assertSame($before, $this->everything());
        self::assertSame('pack_full', ShopRefusal::PackFull->line(), 'Dutch answers it.');

        // Kit worn, with no kit on: nothing comes off, so it needs no room.
        $offer = $this->shop()->offerFor($this->state(), $this->item('red-dot-sight'));
        self::assertSame([ShopRefusal::PackFull, null], [$offer->toPack, $offer->toWear]);
        $this->buyForm('red-dot-sight', wear: true)();
        self::assertSame('red-dot-sight', $this->state()->inventory->worn(Slot::Kit)?->item->id);
        self::assertSame(10, $this->state()->inventory->packCount());

        // With the scope on, other kit worn would put the scope in the pack.
        $this->assertRefused(ShopRefusal::PackFull, $this->buyForm('walkie-talkie', wear: true));
    }

    // The mechanic -------------------------------------------------------------------------------

    public function testTheMechanicPaysLessAndGetsMoreBothWays(): void
    {
        $mechanic = $this->makePlayer('blair@example.com', name: 'Blair', background: Background::Mechanic)->id;
        foreach ([$this->playerId, $mechanic] as $id) {
            $this->states()->setLevel($id, 3, $this->now);
            $this->states()->addSupplies($id, 950, $this->now);
        }
        $rifle = $this->item('deer-rifle');
        self::assertSame([0, 10], [$this->shop()->tradePercent($this->state()), $this->shop()->tradePercent($this->state($mechanic))]);
        self::assertSame([250, 225], [$this->shop()->price($this->state(), $rifle), $this->shop()->price($this->state($mechanic), $rifle)]);

        // A mechanic's form with everyone else's price is out of date.
        $state = $this->state($mechanic);
        $this->assertRefused(
            ShopRefusal::ShopStale,
            fn () => $this->shop()->buy($mechanic, 'deer-rifle', false, 250, $state->supplies, $state->stashed, 0, 0, $state->gameDay, $this->now),
        );

        self::assertSame(225, $this->buyForm('deer-rifle', playerId: $mechanic)()->cost);
        self::assertSame(250, $this->buyForm('deer-rifle')()->cost);
        self::assertSame([775, 750], [$this->state($mechanic)->supplies, $this->state()->supplies]);

        // Selling it back: 75 is 30 percent of 250, and the mechanic gets 10 percent more, rounded up.
        $theirs = $this->sellForm($this->state($mechanic)->inventory->pack[0]->id, $mechanic)();
        $mine = $this->sellForm($this->state()->inventory->pack[0]->id)();
        self::assertSame([83, 75], [$theirs->paid, $mine->paid]);
        self::assertSame([858, 825], [$this->state($mechanic)->supplies, $this->state()->supplies]);

        // The captured piece too.
        $captured = $this->shop()->captured($this->state());
        self::assertSame([1000, 900], [$this->shop()->price($this->state(), $captured), $this->shop()->price($this->state($mechanic), $captured)]);
    }

    // The captured piece -------------------------------------------------------------------------

    public function testTheCapturedPieceIsTheSameForEveryPlayerAtTheirOwnTier(): void
    {
        $other = $this->makePlayer('blair@example.com', name: 'Blair', background: Background::Nurse)->id;
        $this->states()->setLevel($other, 5, $this->now);

        // 2026-12-03: the Iranian cells' armor, at tier 1 for level 1 and tier 3 for level 5.
        $mine = $this->shop()->captured($this->state());
        $theirs = $this->shop()->captured($this->state($other));
        self::assertSame(['insurgent-jacket', 'insurgent-soft-vest'], [$mine->id, $theirs->id]);
        self::assertTrue($mine->isDrop() && $theirs->isDrop());
        self::assertSame(Slot::Armor, $mine->slot);

        // Four times Dutch's price for armor at the tier: 4 x 100 and 4 x 600.
        self::assertSame([400, 2400], [$this->shop()->price($this->state(), $mine), $this->shop()->price($this->state($other), $theirs)]);

        // A reload finds the same piece.
        self::assertSame('insurgent-jacket', $this->shop()->captured($this->state())->id);
    }

    public function testTheCapturedPieceCanBeBoughtOncePerPlayerPerGameDay(): void
    {
        $other = $this->makePlayer('blair@example.com', name: 'Blair', background: Background::Nurse)->id;
        foreach ([$this->playerId, $other] as $id) {
            $this->states()->addSupplies($id, 1000, $this->now);
        }

        $purchase = $this->buyForm('insurgent-jacket')();
        self::assertSame(['insurgent-jacket', 400], [$purchase->item->id, $purchase->cost]);
        $state = $this->state();
        self::assertTrue($state->boughtCapturedToday());
        self::assertSame('2026-12-03', $state->capturedOn);
        self::assertSame(['insurgent-jacket'], self::itemIds($state->inventory->pack));
        self::assertSame([650, 0], $this->supplies());
        self::assertStringContainsString('"item":"insurgent-jacket","captured":true,"worn":false', $this->log());

        // Once a game day, into the pack or worn.
        $before = $this->everything();
        $this->assertRefused(ShopRefusal::CapturedBought, $this->buyForm('insurgent-jacket'));
        $this->assertRefused(ShopRefusal::CapturedBought, $this->buyForm('insurgent-jacket', wear: true));
        $offer = $this->shop()->offerFor($state, $this->shop()->captured($state));
        self::assertSame([ShopRefusal::CapturedBought, ShopRefusal::CapturedBought], [$offer->toPack, $offer->toWear]);
        self::assertNull(ShopRefusal::CapturedBought->line(), 'No line from Dutch: the button is off.');
        self::assertSame($before, $this->everything());

        // Selling it back doesn't put another on the shelf.
        $this->sellForm($state->inventory->pack[0]->id)();
        $this->assertRefused(ShopRefusal::CapturedBought, $this->buyForm('insurgent-jacket'));

        // Another player still can.
        self::assertFalse($this->state($other)->boughtCapturedToday());
        self::assertSame('insurgent-jacket', $this->buyForm('insurgent-jacket', playerId: $other)()->item->id);
        self::assertTrue($this->state($other)->boughtCapturedToday());
    }

    public function testTheCapturedPieceIsGoneAt0400(): void
    {
        $this->states()->addSupplies($this->playerId, 1000, $this->now);
        $this->buyForm('insurgent-jacket')();
        $yesterdays = $this->buyForm('insurgent-jacket');
        $this->assertRefused(ShopRefusal::CapturedBought, $yesterdays);

        // 0359 the next morning: still the same game day.
        $this->now = new \DateTimeImmutable('2026-12-04 08:59:00', new \DateTimeZone('UTC'));
        self::assertSame('2026-12-03', $this->state()->gameDay);
        self::assertSame('insurgent-jacket', $this->shop()->captured($this->state())->id);
        self::assertTrue($this->state()->boughtCapturedToday());

        // 0400: a new game day, a new piece, and one more to buy.
        $this->now = new \DateTimeImmutable('2026-12-04 09:00:00', new \DateTimeZone('UTC'));
        $state = $this->state();
        self::assertSame('2026-12-04', $state->gameDay);
        self::assertFalse($state->boughtCapturedToday());
        self::assertSame('makarov-pm', $this->shop()->captured($state)->id);

        $before = $this->everything();
        $this->assertRefused(ShopRefusal::CapturedGone, $yesterdays, "Yesterday's form.");
        $this->assertRefused(
            ShopRefusal::NotOnShelf,
            fn () => $this->shop()->buy($this->playerId, 'insurgent-jacket', false, 400, $state->supplies, $state->stashed, 1, 0, '2026-12-04', $this->now),
            "Today's form can't name yesterday's piece.",
        );
        self::assertSame($before, $this->everything());

        self::assertSame('makarov-pm', $this->buyForm('makarov-pm')()->item->id);
        self::assertSame('2026-12-04', $this->state()->capturedOn);
        $this->assertRefused(ShopRefusal::CapturedBought, $this->buyForm('makarov-pm'));
    }

    // Selling ------------------------------------------------------------------------------------

    public function testASaleTakesAPackItemAndPaysIntoWhatIsCarried(): void
    {
        $this->states()->setStashed($this->playerId, 70, $this->now);
        $pistol = $this->give('makarov-pm');

        $sale = $this->sellForm($pistol)();

        self::assertSame(['makarov-pm', 30], [$sale->item->id, $sale->paid], '30 percent of Dutch\'s 100 for tier 1.');
        self::assertSame([80, 70], $this->supplies(), 'Into what is carried. The stash is untouched.');
        self::assertSame([], $this->state()->inventory->pack);
        self::assertSame(2, $this->gearRows(), 'The row is gone.');
        self::assertStringContainsString(
            'Shop sell {"player_id":' . $this->playerId . ',"level":1,"item":"makarov-pm","paid":30,"carried_now":80}',
            $this->log(),
        );
    }

    public function testNothingWornCanBeSold(): void
    {
        $this->states()->addSupplies($this->playerId, 50, $this->now);
        $this->buyForm('red-dot-sight', wear: true)();
        $before = $this->everything();

        foreach ([Slot::Weapon, Slot::Armor, Slot::Kit] as $slot) {
            $this->assertRefused(ShopRefusal::NotInPack, $this->sellForm($this->worn($slot)->id), $slot->value);
        }

        self::assertSame($before, $this->everything());
    }

    public function testADropStillWaitingCantBeSold(): void
    {
        $won = $this->win($this->startFight(Risk::Patrol, 'motor-rifleman'), self::DROPS, self::WEAPON);
        self::assertSame('makarov-pm', $won->drop?->itemId);
        $state = $this->state();
        self::assertSame([], $state->inventory->pack, 'A drop waits on the patrol, not in the pack.');
        self::assertNull($this->shop()->blocked($this->state(), $this->patrols()->latest($this->playerId)), 'The shop is open.');
        $before = $this->everything();

        foreach ([0, 999999] as $row) {
            $this->assertRefused(
                ShopRefusal::NotInPack,
                fn () => $this->shop()->sell($this->playerId, $row, 'makarov-pm', $state->supplies, $this->now),
                "Row {$row}",
            );
        }
        self::assertSame($before, $this->everything());

        // Packed, it is the player's, and Dutch buys it.
        $packed = $this->gear()->takeDrop($this->playerId, $won->serial, 'makarov-pm', DropStatus::Packed, 0, $this->now);
        self::assertSame(30, $this->sellForm($packed->pack[0]->id)()->paid);
    }

    public function testNoPlayerCanSellAnotherPlayersGear(): void
    {
        $other = $this->makePlayer('blair@example.com', name: 'Blair', background: Background::Nurse)->id;
        $theirs = $this->gear()->give($other, 'makarov-pm', $this->now)->pack[0]->id;
        $before = $this->everything();

        $this->assertRefused(ShopRefusal::NotInPack, fn () => $this->shop()->sell($this->playerId, $theirs, 'makarov-pm', 50, $this->now));

        self::assertSame($before, $this->everything());
        self::assertSame([$theirs], self::ids($this->state($other)->inventory->pack));
    }

    public function testASaleNeverPutsMoreInHandThanTheGameCanStore(): void
    {
        $pistol = $this->give('makarov-pm');
        $this->states()->addSupplies($this->playerId, PlayerStates::MAX_SUPPLIES - 50 - 29, $this->now);
        $before = $this->everything();

        $this->assertRefused(ShopRefusal::TooMuch, $this->sellForm($pistol), '30 more would be one too many.');
        self::assertSame($before, $this->everything());

        // Exactly the most is fine.
        $other = $this->makePlayer('blair@example.com', name: 'Blair', background: Background::Nurse)->id;
        $this->states()->addSupplies($other, PlayerStates::MAX_SUPPLIES - 50 - 30, $this->now);
        $theirs = $this->gear()->give($other, 'makarov-pm', $this->now)->pack[0]->id;
        $this->sellForm($theirs, $other)();
        self::assertSame(PlayerStates::MAX_SUPPLIES, $this->state($other)->supplies);
    }

    // Forms that are resent, stale or from a second tab --------------------------------------------

    public function testAResentBuyOrSaleChangesNothing(): void
    {
        $this->states()->addSupplies($this->playerId, 100, $this->now);

        // A double tap or a reload sends the same form again.
        $buy = $this->buyForm('red-dot-sight');
        $buy();
        $after = $this->everything();
        $this->assertRefused(ShopRefusal::ShopStale, $buy);
        self::assertSame($after, $this->everything());
        self::assertSame([100, 0], $this->supplies());

        // Worn with nothing to take off, the pack stays the same, and the supplies still tell.
        $wear = $this->buyForm('walkie-talkie', wear: true);
        $wear();
        $after = $this->everything();
        $this->assertRefused(ShopRefusal::ShopStale, $wear);
        self::assertSame($after, $this->everything());
        self::assertSame([50, 0], $this->supplies());

        $sell = $this->sellForm($this->state()->inventory->pack[0]->id);
        $sell();
        $after = $this->everything();
        $this->assertRefused(ShopRefusal::NotInPack, $sell);
        self::assertSame($after, $this->everything());
        self::assertSame([65, 0], $this->supplies(), 'Paid once.');
    }

    public function testTwoTabsNeverBuyOrSellTwice(): void
    {
        $this->states()->setLevel($this->playerId, 3, $this->now);
        $this->states()->addSupplies($this->playerId, 450, $this->now);
        $pistol = $this->give('makarov-pm');

        // Both tabs show 500 carried, the pistol in the pack and the shotgun worn.
        $first = ['buy' => $this->buyForm('deer-rifle', wear: true), 'sell' => $this->sellForm($pistol)];
        $second = ['buy' => $this->buyForm('leather-riding-jacket'), 'sell' => $this->sellForm($pistol)];

        // The first tab sells the pistol.
        $first['sell']();
        self::assertSame([530, 0], $this->supplies());

        // The second tab still shows it, and the supplies it had.
        $after = $this->everything();
        $this->assertRefused(ShopRefusal::NotInPack, $second['sell'], 'Sold once.');
        $this->assertRefused(ShopRefusal::ShopStale, $second['buy'], 'The supplies changed.');
        $this->assertRefused(ShopRefusal::ShopStale, $first['buy'], 'Its own page is out of date too.');
        self::assertSame($after, $this->everything());

        // A fresh page buys, and the other tab's fresh page sees the rifle worn and the shotgun packed.
        $fresh = $this->buyForm('deer-rifle', wear: true);
        $other = $this->buyForm('deer-rifle', wear: true);
        $fresh();
        $this->assertRefused(ShopRefusal::ShopStale, $other);
        self::assertSame([280, 0], $this->supplies());
        self::assertSame(['farm-shotgun'], self::itemIds($this->state()->inventory->pack));
        self::assertSame(3, $this->gearRows(), 'Nothing copied, nothing lost.');
    }

    public function testAFormThatDoesNotMatchIsRefusedAndChangesNothing(): void
    {
        $this->states()->setLevel($this->playerId, 3, $this->now);
        $this->states()->addSupplies($this->playerId, 950, $this->now);
        $pistol = $this->give('makarov-pm');
        $coat = $this->worn(Slot::Armor);
        $buy = fn (string $id, bool $wear, int $price, int $carried, int $stashed, int $pack, int $worn): \Closure => fn (): Purchase => $this->shop()->buy(
            $this->playerId,
            $id,
            $wear,
            $price,
            $carried,
            $stashed,
            $pack,
            $worn,
            '2026-12-03',
            $this->now,
        );
        $sell = fn (int $row, string $id, int $carried): \Closure => fn (): Sale => $this->shop()->sell($this->playerId, $row, $id, $carried, $this->now);
        $before = $this->everything();

        // The page showed 1000 carried, nothing stashed, the pistol in the pack and the shotgun worn.
        // Each form below gets one thing wrong.
        foreach ([
            'Another price' => [ShopRefusal::ShopStale, $buy('deer-rifle', false, 225, 1000, 0, 1, 0)],
            'Other supplies carried' => [ShopRefusal::ShopStale, $buy('deer-rifle', false, 250, 999, 0, 1, 0)],
            'Other supplies stashed' => [ShopRefusal::ShopStale, $buy('deer-rifle', false, 250, 1000, 1, 1, 0)],
            'Another pack' => [ShopRefusal::ShopStale, $buy('deer-rifle', false, 250, 1000, 0, 0, 0)],
            'Worn, with nothing worn, when the shotgun is' => [ShopRefusal::ShopStale, $buy('deer-rifle', true, 250, 1000, 0, 1, 0)],
            'Worn, with the coat as the weapon worn' => [ShopRefusal::ShopStale, $buy('deer-rifle', true, 250, 1000, 0, 1, $coat->id)],
            'An item the game does not know' => [ShopRefusal::NotOnShelf, $buy('laser-rifle', false, 250, 1000, 0, 1, 0)],
            "A drop that is not today's captured piece" => [ShopRefusal::NotOnShelf, $buy('makarov-pm', false, 1000, 1000, 0, 1, 0)],
            "Today's captured piece at another tier" => [ShopRefusal::NotOnShelf, $buy('insurgent-jacket', false, 400, 1000, 0, 1, 0)],
            'A sale of another item for the row' => [ShopRefusal::NotInPack, $sell($pistol, 'aks-74u', 1000)],
            'A sale of a row that does not exist' => [ShopRefusal::NotInPack, $sell(999999, 'makarov-pm', 1000)],
            'A sale with other supplies carried' => [ShopRefusal::ShopStale, $sell($pistol, 'makarov-pm', 999)],
        ] as $case => [$refusal, $action]) {
            $this->assertRefused($refusal, $action, $case);
        }

        self::assertSame($before, $this->everything());
        self::assertSame('deer-rifle', $buy('deer-rifle', false, 250, 1000, 0, 1, 0)()->item->id, 'The form that matches goes through.');
    }

    // When the shop is open ----------------------------------------------------------------------

    public function testTheShopWaitsWhileAFightOrAChoiceIsOpen(): void
    {
        $this->states()->addSupplies($this->playerId, 100, $this->now);
        $pistol = $this->give('makarov-pm');
        $fight = $this->startFight(Risk::Patrol, 'motor-rifleman');
        $before = $this->everything();

        $this->assertRefused(ShopRefusal::FightOpen, $this->buyForm('red-dot-sight'));
        $this->assertRefused(ShopRefusal::FightOpen, $this->sellForm($pistol));
        self::assertSame(ShopRefusal::FightOpen, $this->shop()->blocked($this->state(), $this->patrols()->latest($this->playerId)));
        self::assertSame($before, $this->everything());

        $this->win($fight, self::NO_DROP);
        self::assertNull($this->shop()->blocked($this->state(), $this->patrols()->latest($this->playerId)));

        $this->dice->then(1, 1);
        $this->patrols()->start($this->playerId, $fight->serial, Risk::Patrol, $this->now);
        $before = $this->everything();
        $this->assertRefused(ShopRefusal::EventOpen, $this->buyForm('red-dot-sight'));
        $this->assertRefused(ShopRefusal::EventOpen, $this->sellForm($pistol));
        self::assertSame(ShopRefusal::EventOpen, $this->shop()->blocked($this->state(), $this->patrols()->latest($this->playerId)));
        self::assertSame($before, $this->everything());
    }

    public function testAPlayerOutUntil0400CanStillTrade(): void
    {
        $this->states()->addSupplies($this->playerId, 100, $this->now);
        $pistol = $this->give('makarov-pm');
        $this->states()->setOutUntilReset($this->playerId, true, $this->now);

        $this->buyForm('red-dot-sight')();
        $this->sellForm($pistol)();

        self::assertTrue($this->state()->outUntilReset);
        self::assertSame(['red-dot-sight'], self::itemIds($this->state()->inventory->pack));
        self::assertSame([130, 0], $this->supplies());
    }

    // Helpers -------------------------------------------------------------------------------------

    /**
     * The buy form as the shop page shows it now. Each call of the closure sends it, as a double tap
     * or a second tab would.
     *
     * @return \Closure(): Purchase
     */
    private function buyForm(string $itemId, bool $wear = false, ?int $playerId = null): \Closure
    {
        $playerId ??= $this->playerId;
        $state = $this->state($playerId);
        $item = $this->item($itemId);
        $price = $this->shop()->price($state, $item);
        $worn = $state->inventory->worn($item->slot)->id ?? 0;
        [$carried, $stashed, $pack, $day] = [$state->supplies, $state->stashed, $state->inventory->packCount(), $state->gameDay];

        return fn (): Purchase => $this->shop()->buy($playerId, $itemId, $wear, $price, $carried, $stashed, $pack, $worn, $day, $this->now);
    }

    /**
     * The sell form for an item the player owns, as the shop page shows it now.
     *
     * @return \Closure(): Sale
     */
    private function sellForm(int $row, ?int $playerId = null): \Closure
    {
        $playerId ??= $this->playerId;
        $state = $this->state($playerId);
        $owned = $state->inventory->find($row);
        self::assertNotNull($owned);
        [$itemId, $carried] = [$owned->item->id, $state->supplies];

        return fn (): Sale => $this->shop()->sell($playerId, $row, $itemId, $carried, $this->now);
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

    private function worn(Slot $slot): OwnedItem
    {
        $worn = $this->state()->inventory->worn($slot);
        self::assertNotNull($worn);

        return $worn;
    }

    private function item(string $itemId): GearItem
    {
        $item = $this->armory()->find($itemId);
        self::assertNotNull($item);

        return $item;
    }

    /**
     * Start a fight with this enemy: no event, then its role, its side, and the seed.
     */
    private function startFight(Risk $risk, string $enemyId, int $serial = 0): Patrol
    {
        $enemy = Catalog::load(self::ROOT . '/config')->enemy($enemyId);
        $rules = PatrolRules::fromBalance($this->balance());
        $role = 1;
        foreach ($rules->roleWeights($risk) as $name => $weight) {
            if ($name === $enemy->role->value) {
                break;
            }
            $role += $weight;
        }
        $side = 1;
        foreach ($rules->factionWeights() as $faction => $weight) {
            if ($faction === $enemy->faction->value) {
                break;
            }
            $side += $weight;
        }

        $this->dice->then(100, $role, $side, 0, self::SEED);
        $patrol = $this->patrols()->start($this->playerId, $serial, $risk, $this->now);
        self::assertSame($enemyId, $patrol->fight?->enemyId);

        return $patrol;
    }

    /**
     * Win the fight with Fight it out: every shot hits at the top swing, and the enemy misses every
     * answer. Then the drop's rolls.
     */
    private function win(Patrol $patrol, int ...$dropRolls): Patrol
    {
        $fight = $patrol->fight;
        self::assertNotNull($fight);
        $stats = $this->state()->stats;
        $combat = CombatRules::fromBalance($this->balance());
        $damage = $combat->damage($stats->attack, $fight->enemy->defense, 125, $stats->damagePercent);
        $rounds = intdiv($fight->enemyHealth + $damage - 1, $damage);
        foreach (range(1, $rounds) as $round) {
            $this->dice->then(1, 125);
            if ($round < $rounds) {
                $this->dice->then(100);
            }
        }
        $this->dice->then(...$dropRolls);

        $won = $this->patrols()->move($this->playerId, $patrol->serial, $fight->round, Move::FightItOut, $this->now);
        self::assertSame(PatrolStatus::Won, $won->status);
        self::assertSame(0, $this->dice->left(), 'Every roll used.');

        return $won;
    }

    /**
     * @param \Closure(): mixed $action
     */
    private function assertRefused(ShopRefusal $refusal, \Closure $action, string $message = ''): void
    {
        try {
            $action();
            self::fail('Expected the refusal ' . $refusal->name . ($message === '' ? '' : ': ' . $message));
        } catch (ShopRefused $refused) {
            self::assertSame($refusal, $refused->refusal, $message);
        }
    }

    /**
     * The supplies carried and stashed.
     *
     * @return array{int, int}
     */
    private function supplies(?int $playerId = null): array
    {
        $state = $this->state($playerId);

        return [$state->supplies, $state->stashed];
    }

    /**
     * Everything a trade could change, for comparing before and after: the supplies, the day the
     * captured piece was last bought, and every row of gear as [id, item, worn].
     *
     * @return array{array{int, int}, ?string, list<array{int, string, string|null}>}
     */
    private function everything(): array
    {
        return [
            $this->supplies(),
            $this->state()->capturedOn,
            array_map(
                static fn (array $row): array => [Row::int($row, 'id'), Row::string($row, 'item_id'), Row::nullableString($row, 'worn')],
                $this->db->fetchAll('SELECT id, item_id, worn FROM player_gear WHERE player_id = ? ORDER BY id', [$this->playerId]),
            ),
        ];
    }

    private function gearRows(): int
    {
        return count($this->db->fetchAll('SELECT id FROM player_gear WHERE player_id = ?', [$this->playerId]));
    }

    /**
     * @param list<OwnedItem> $items
     * @return list<int>
     */
    private static function ids(array $items): array
    {
        return array_map(static fn (OwnedItem $owned): int => $owned->id, $items);
    }

    /**
     * @param list<OwnedItem> $items
     * @return list<string>
     */
    private static function itemIds(array $items): array
    {
        return array_map(static fn (OwnedItem $owned): string => $owned->item->id, $items);
    }

    private function shop(): Shop
    {
        return new Shop($this->db, $this->states(), $this->patrols(), ShopRules::fromBalance($this->balance(), $this->armory()->rules()), $this->logger);
    }

    private function gear(): PlayerGear
    {
        return new PlayerGear($this->db, $this->states(), $this->patrols(), $this->logger);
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
        );
    }

    private function states(): PlayerStates
    {
        return new PlayerStates($this->db, $this->clock, $this->balance(), Catalog::load(self::ROOT . '/config'));
    }

    private function state(?int $playerId = null): PlayerState
    {
        return $this->states()->current($playerId ?? $this->playerId, $this->now);
    }

    private function armory(): Armory
    {
        return Armory::fromBalance($this->balance(), Catalog::load(self::ROOT . '/config'));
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
