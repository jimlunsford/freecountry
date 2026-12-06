<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Game;

use FreeCountry\Balance\Balance;
use FreeCountry\Database\Row;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Faction;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\GearRefusal;
use FreeCountry\Game\Gear\GearRefused;
use FreeCountry\Game\Gear\Inventory;
use FreeCountry\Game\Gear\KitKind;
use FreeCountry\Game\Gear\OwnedItem;
use FreeCountry\Game\Gear\PlayerGear;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\Patrol\DropStatus;
use FreeCountry\Game\Patrol\Patrol;
use FreeCountry\Game\Patrol\PatrolRefused;
use FreeCountry\Game\Patrol\PatrolRules;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\Patrol\PatrolStatus;
use FreeCountry\Game\Patrol\Refusal;
use FreeCountry\Game\Patrol\Risk;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Tests\Support\AccountTestCase;
use FreeCountry\Tests\Support\ScriptedDice;

/**
 * Gear on the server: starting gear and the deploy grant, wearing, packing, leaving and swapping
 * with the pack limit, drops on wins, and forms that are resent, stale or from a second tab. The
 * dice are scripted, with the numbers in config/balance.php and the ids in config/gear.php.
 */
final class PlayerGearTest extends AccountTestCase
{
    private const SEED = 4242;

    /** A win's last roll is for a drop: 1 drops, and the next roll picks the slot. */
    private const DROPS = 1;

    private const NO_DROP = 2;

    /** The slot roll after a drop: 0 is a weapon, 1 armor. */
    private const WEAPON = 0;

    private const ARMOR = 1;

    private ScriptedDice $dice;

    private int $playerId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dice = new ScriptedDice();
        $this->playerId = $this->makePlayer()->id;
    }

    // Starting gear and the deploy grant ----------------------------------------------------------

    public function testANewPlayerStartsWearingDutchsTier1WeaponAndArmor(): void
    {
        $state = $this->state();

        self::assertSame('farm-shotgun', $state->inventory->worn(Slot::Weapon)?->item->id);
        self::assertSame('canvas-work-coat', $state->inventory->worn(Slot::Armor)?->item->id);
        self::assertNull($state->inventory->worn(Slot::Kit), 'No kit to start.');
        self::assertSame([], $state->inventory->pack);
        self::assertSame([12, 6], [$state->stats->attack, $state->stats->defense], "Phase 2's numbers.");
        self::assertSame(2, $this->gearRows());

        $this->state();
        self::assertSame(2, $this->gearRows(), 'Granted once.');
    }

    public function testOnDeployEveryPlayerGetsDutchsTierForTheirLevelWornSoNobodyIsWeaker(): void
    {
        $standIn = [1 => [12, 6], 2 => [13, 7], 3 => [15, 9], 4 => [16, 10], 5 => [18, 12], 6 => [19, 13], 7 => [21, 15], 8 => [22, 16], 9 => [24, 18], 10 => [25, 19]];
        $armory = $this->armory();

        foreach ($standIn as $level => $stats) {
            // A player from before gear: their day is stored, and player_gear has nothing for them,
            // as just after migration 0015.
            $this->states()->setLevel($this->playerId, $level, $this->now);
            $this->db->execute('DELETE FROM player_gear WHERE player_id = ?', [$this->playerId]);

            $state = $this->state();
            $tier = $armory->rules()->tier($level);
            self::assertSame($armory->dutch(Slot::Weapon, $tier)->id, $state->inventory->worn(Slot::Weapon)?->item->id, "Level {$level}");
            self::assertSame($armory->dutch(Slot::Armor, $tier)->id, $state->inventory->worn(Slot::Armor)?->item->id, "Level {$level}");
            self::assertSame($stats, [$state->stats->attack, $state->stats->defense], "Level {$level}: what the stand-in gave.");
            self::assertSame(2, $this->gearRows());
        }
    }

    public function testTheGrantOnlyFillsAnEmptySlot(): void
    {
        // As when a second page opened at once granted the weapon first.
        $this->db->execute(
            'INSERT INTO player_gear (player_id, item_id, worn, created_at) VALUES (?, ?, ?, ?)',
            [$this->playerId, 'makarov-pm', 'weapon', '2026-12-03 15:00:00'],
        );

        $state = $this->state();

        self::assertSame('makarov-pm', $state->inventory->worn(Slot::Weapon)?->item->id, 'Kept.');
        self::assertSame('canvas-work-coat', $state->inventory->worn(Slot::Armor)?->item->id, 'Granted.');
        self::assertSame(2, $this->gearRows());
    }

    public function testAnItemIdTheGameNoLongerKnowsIsLeftOut(): void
    {
        $this->state();
        $this->db->execute(
            'INSERT INTO player_gear (player_id, item_id, worn, created_at) VALUES (?, ?, NULL, ?)',
            [$this->playerId, 'no-such-item', '2026-12-03 15:00:00'],
        );

        self::assertSame([], $this->state()->inventory->pack);
    }

    // Wearing, swapping and leaving ----------------------------------------------------------------

    public function testWearingAPackItemPutsWhatWasWornInThePack(): void
    {
        $row = $this->give('makarov-pm');
        $shotgun = $this->worn(Slot::Weapon);

        $after = $this->gear()->wear($this->playerId, $row, 'makarov-pm', $shotgun->id, $this->now);

        $pistol = $after->worn(Slot::Weapon);
        self::assertNotNull($pistol);
        self::assertSame([$row, 'makarov-pm'], [$pistol->id, $pistol->item->id], 'The same row, worn now.');
        self::assertSame([$shotgun->id], self::ids($after->pack), 'The shotgun went in the pack.');
        self::assertSame(1, $after->packCount(), 'A swap keeps the count.');
        self::assertSame([13, 6], [$this->state()->stats->attack, $this->state()->stats->defense], 'The drop adds 1 more Attack.');
        self::assertStringContainsString('"action":"wear","item":"makarov-pm","off":"farm-shotgun","pack":1', $this->log());

        // And back again.
        $back = $this->gear()->wear($this->playerId, $shotgun->id, 'farm-shotgun', $row, $this->now);
        self::assertSame('farm-shotgun', $back->worn(Slot::Weapon)?->item->id);
        self::assertSame([12, 6], [$this->state()->stats->attack, $this->state()->stats->defense]);
    }

    public function testKitGoesInTheEmptyKitSlotAndASwapPacksTheOldKit(): void
    {
        $scope = $this->give('red-dot-sight');
        $radio = $this->give('walkie-talkie');

        $after = $this->gear()->wear($this->playerId, $scope, 'red-dot-sight', 0, $this->now);
        self::assertSame($scope, $after->worn(Slot::Kit)?->id);
        self::assertSame([$radio], self::ids($after->pack));
        self::assertSame(50, $this->state()->stats->loadout->kitBonus(KitKind::Scope));

        $swapped = $this->gear()->wear($this->playerId, $radio, 'walkie-talkie', $scope, $this->now);
        self::assertSame($radio, $swapped->worn(Slot::Kit)?->id);
        self::assertSame([$scope], self::ids($swapped->pack));
        self::assertSame([0, 5], [$this->state()->stats->loadout->kitBonus(KitKind::Scope), $this->state()->stats->loadout->kitBonus(KitKind::Radio)]);
    }

    public function testWornKitComesOffIntoThePack(): void
    {
        $scope = $this->give('red-dot-sight');
        $this->gear()->wear($this->playerId, $scope, 'red-dot-sight', 0, $this->now);
        self::assertSame(50, $this->state()->stats->loadout->kitBonus(KitKind::Scope));

        $after = $this->gear()->takeOff($this->playerId, $scope, 'red-dot-sight', $this->now);

        self::assertNull($after->worn(Slot::Kit));
        self::assertSame([$scope], self::ids($after->pack), 'The same row, in the pack now.');
        self::assertSame(0, $this->state()->stats->loadout->kitBonus(KitKind::Scope));
        self::assertStringContainsString('"action":"take-off","item":"red-dot-sight","off":null,"pack":1', $this->log());

        // A double tap finds it in the pack already.
        $before = $this->snapshot();
        $this->assertRefused(GearRefusal::GearStale, fn () => $this->gear()->takeOff($this->playerId, $scope, 'red-dot-sight', $this->now));
        self::assertSame($before, $this->snapshot());

        // And it goes back on.
        $this->gear()->wear($this->playerId, $scope, 'red-dot-sight', 0, $this->now);
        self::assertSame($scope, $this->worn(Slot::Kit)->id);
    }

    public function testOnlyWornKitComesOffAndOnlyWithRoomInThePack(): void
    {
        $scope = $this->give('red-dot-sight');
        $this->gear()->wear($this->playerId, $scope, 'red-dot-sight', 0, $this->now);
        $shotgun = $this->worn(Slot::Weapon);
        $coat = $this->worn(Slot::Armor);
        $radio = $this->give('walkie-talkie');
        $before = $this->snapshot();

        foreach ([
            'A weapon is only swapped' => fn () => $this->gear()->takeOff($this->playerId, $shotgun->id, 'farm-shotgun', $this->now),
            'Armor is only swapped' => fn () => $this->gear()->takeOff($this->playerId, $coat->id, 'canvas-work-coat', $this->now),
            'Kit in the pack' => fn () => $this->gear()->takeOff($this->playerId, $radio, 'walkie-talkie', $this->now),
            'Another item id for the row' => fn () => $this->gear()->takeOff($this->playerId, $scope, 'walkie-talkie', $this->now),
            'A row that does not exist' => fn () => $this->gear()->takeOff($this->playerId, 999999, 'red-dot-sight', $this->now),
        ] as $case => $action) {
            $this->assertRefused(GearRefusal::GearStale, $action, $case);
        }
        self::assertSame($before, $this->snapshot());

        // A full pack has no room for it.
        foreach (range(1, 9) as $item) {
            $this->give('makarov-pm');
        }
        $full = $this->snapshot();
        $this->assertRefused(GearRefusal::PackFull, fn () => $this->gear()->takeOff($this->playerId, $scope, 'red-dot-sight', $this->now));
        self::assertSame($full, $this->snapshot());
        self::assertSame('red-dot-sight', $this->worn(Slot::Kit)->item->id);
    }

    public function testKitStaysOnWhileAFightIsOpen(): void
    {
        $scope = $this->give('red-dot-sight');
        $this->gear()->wear($this->playerId, $scope, 'red-dot-sight', 0, $this->now);
        $fight = $this->startFight(Risk::Patrol, 'motor-rifleman');

        $this->assertRefused(GearRefusal::FightOpen, fn () => $this->gear()->takeOff($this->playerId, $scope, 'red-dot-sight', $this->now));
        self::assertSame($scope, $this->worn(Slot::Kit)->id);

        $this->win($fight, self::NO_DROP);
        self::assertNull($this->gear()->takeOff($this->playerId, $scope, 'red-dot-sight', $this->now)->worn(Slot::Kit));
    }

    public function testNoWearingAnItemAboveYourLevel(): void
    {
        $rifle = $this->give('m4-carbine');
        $shotgun = $this->worn(Slot::Weapon);

        $this->assertRefused(GearRefusal::AboveLevel, fn () => $this->gear()->wear($this->playerId, $rifle, 'm4-carbine', $shotgun->id, $this->now));
        self::assertSame('farm-shotgun', $this->worn(Slot::Weapon)->item->id, 'Nothing changed.');
        self::assertSame([$rifle], self::ids($this->state()->inventory->pack));

        $this->states()->setLevel($this->playerId, 8, $this->now);
        $this->assertRefused(GearRefusal::AboveLevel, fn () => $this->gear()->wear($this->playerId, $rifle, 'm4-carbine', $shotgun->id, $this->now), 'Tier 5 needs level 9.');

        $this->states()->setLevel($this->playerId, 9, $this->now);
        $after = $this->gear()->wear($this->playerId, $rifle, 'm4-carbine', $shotgun->id, $this->now);
        self::assertSame('m4-carbine', $after->worn(Slot::Weapon)?->item->id);
    }

    public function testLeavingAPackItemIsForGoodAndWornGearCanOnlyBeSwapped(): void
    {
        $pistol = $this->give('makarov-pm');
        $vest = $this->give('gorka-suit');

        $after = $this->gear()->leave($this->playerId, $pistol, 'makarov-pm', $this->now);
        self::assertSame([$vest], self::ids($after->pack));
        self::assertSame(3, $this->gearRows(), 'The row is gone.');
        self::assertStringContainsString('"action":"leave","item":"makarov-pm"', $this->log());

        $shotgun = $this->worn(Slot::Weapon);
        $this->assertRefused(GearRefusal::GearStale, fn () => $this->gear()->leave($this->playerId, $shotgun->id, 'farm-shotgun', $this->now));
        self::assertSame('farm-shotgun', $this->worn(Slot::Weapon)->item->id, 'Worn gear never goes.');
    }

    public function testThePackHoldsTenItems(): void
    {
        $rows = [];
        foreach (range(1, 10) as $item) {
            $rows[] = $this->give('makarov-pm');
        }
        self::assertTrue($this->state()->inventory->packFull());

        try {
            $this->give('gorka-suit');
            self::fail('The eleventh item must be refused.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('Your pack is full: 10 of 10.', $exception->getMessage());
        }
        self::assertSame(12, $this->gearRows());

        // A swap with a full pack still works: one in, one out.
        $shotgun = $this->worn(Slot::Weapon);
        $after = $this->gear()->wear($this->playerId, $rows[0], 'makarov-pm', $shotgun->id, $this->now);
        self::assertSame(10, $after->packCount());
        self::assertContains($shotgun->id, self::ids($after->pack));
    }

    // Forms that are resent, stale or from a second tab --------------------------------------------

    public function testAResentWearIsRefusedAndChangesNothing(): void
    {
        $row = $this->give('makarov-pm');
        $shotgun = $this->worn(Slot::Weapon);
        $this->gear()->wear($this->playerId, $row, 'makarov-pm', $shotgun->id, $this->now);
        $before = $this->snapshot();

        // A double tap or a reload sends the same form again.
        $this->assertRefused(GearRefusal::GearStale, fn () => $this->gear()->wear($this->playerId, $row, 'makarov-pm', $shotgun->id, $this->now));

        self::assertSame($before, $this->snapshot());
    }

    public function testAFormThatDoesNotMatchTheGearIsRefused(): void
    {
        $pistol = $this->give('makarov-pm');
        $coat = $this->give('gorka-suit');
        $shotgun = $this->worn(Slot::Weapon);
        $before = $this->snapshot();

        foreach ([
            'Another item id for the row' => fn () => $this->gear()->wear($this->playerId, $pistol, 'aks-74u', $shotgun->id, $this->now),
            'Another worn row than the one worn' => fn () => $this->gear()->wear($this->playerId, $pistol, 'makarov-pm', $coat, $this->now),
            'Nothing worn, when something is' => fn () => $this->gear()->wear($this->playerId, $pistol, 'makarov-pm', 0, $this->now),
            'A row that does not exist' => fn () => $this->gear()->wear($this->playerId, 999999, 'makarov-pm', $shotgun->id, $this->now),
            'A leave for another item id' => fn () => $this->gear()->leave($this->playerId, $coat, 'makarov-pm', $this->now),
        ] as $case => $action) {
            $this->assertRefused(GearRefusal::GearStale, $action, $case);
        }

        self::assertSame($before, $this->snapshot());
    }

    public function testNoPlayerCanWearOrLeaveAnotherPlayersGear(): void
    {
        $other = $this->makePlayer('blair@example.com', name: 'Blair')->id;
        $theirs = $this->gear()->give($other, 'makarov-pm', $this->now)->pack[0]->id;
        $shotgun = $this->worn(Slot::Weapon);

        $this->assertRefused(GearRefusal::GearStale, fn () => $this->gear()->wear($this->playerId, $theirs, 'makarov-pm', $shotgun->id, $this->now));
        $this->assertRefused(GearRefusal::GearStale, fn () => $this->gear()->leave($this->playerId, $theirs, 'makarov-pm', $this->now));

        self::assertSame([$theirs], self::ids($this->states()->current($other, $this->now)->inventory->pack));
        self::assertSame('farm-shotgun', $this->worn(Slot::Weapon)->item->id);
    }

    public function testTwoTabsNeverCopyLoseOrWearAnItemTwice(): void
    {
        // Both tabs show the pistol in the pack and the shotgun worn.
        $pistol = $this->give('makarov-pm');
        $shotgun = $this->worn(Slot::Weapon);

        // The first tab wears the pistol.
        $this->gear()->wear($this->playerId, $pistol, 'makarov-pm', $shotgun->id, $this->now);
        $before = $this->snapshot();

        // The second tab still shows it in the pack.
        $this->assertRefused(GearRefusal::GearStale, fn () => $this->gear()->leave($this->playerId, $pistol, 'makarov-pm', $this->now), 'It is worn now: no leaving it.');
        $this->assertRefused(GearRefusal::GearStale, fn () => $this->gear()->wear($this->playerId, $pistol, 'makarov-pm', $shotgun->id, $this->now), 'No wearing it twice.');

        self::assertSame($before, $this->snapshot());
        self::assertSame(3, $this->gearRows(), 'Nothing copied, nothing lost.');

        // The second tab leaves the shotgun, now in the pack, which the first tab also shows.
        $this->gear()->leave($this->playerId, $shotgun->id, 'farm-shotgun', $this->now);
        $this->assertRefused(GearRefusal::GearStale, fn () => $this->gear()->wear($this->playerId, $shotgun->id, 'farm-shotgun', $pistol, $this->now), 'Gone.');
        self::assertSame(2, $this->gearRows());
    }

    public function testGearWaitsWhileAFightOrAChoiceIsOpen(): void
    {
        $pistol = $this->give('makarov-pm');
        $shotgun = $this->worn(Slot::Weapon);
        $fight = $this->startFight(Risk::Patrol, 'motor-rifleman');

        $this->assertRefused(GearRefusal::FightOpen, fn () => $this->gear()->wear($this->playerId, $pistol, 'makarov-pm', $shotgun->id, $this->now));
        $this->assertRefused(GearRefusal::FightOpen, fn () => $this->gear()->leave($this->playerId, $pistol, 'makarov-pm', $this->now));
        self::assertSame(GearRefusal::FightOpen, $this->gear()->blocked($this->state(), $this->patrols()->latest($this->playerId)));

        $this->win($fight, self::NO_DROP);
        self::assertNull($this->gear()->blocked($this->state(), $this->patrols()->latest($this->playerId)));

        $this->dice->then(1, 1);
        $this->patrols()->start($this->playerId, 1, Risk::Patrol, $this->now);
        $this->assertRefused(GearRefusal::EventOpen, fn () => $this->gear()->wear($this->playerId, $pistol, 'makarov-pm', $shotgun->id, $this->now));
        self::assertSame('farm-shotgun', $this->worn(Slot::Weapon)->item->id);
    }

    // Drops ---------------------------------------------------------------------------------------

    public function testAWinCanDropTheBeatenSidesWeaponOrArmorAtThePlayersTier(): void
    {
        $armory = $this->armory();
        $serial = 0;

        foreach ([
            ['motor-rifleman', Faction::Russia, self::WEAPON],
            ['sicario', Faction::ElCorredor, self::ARMOR],
            ['pla-infantryman', Faction::China, self::WEAPON],
            ['kpa-rifleman', Faction::NorthKorea, self::ARMOR],
            ['insurgent-rifleman', Faction::IranCells, self::WEAPON],
            ['gunrunner', Faction::LaLlave, self::ARMOR],
        ] as [$enemyId, $faction, $slotRoll]) {
            $won = $this->win($this->startFight(Risk::Patrol, $enemyId, $serial), self::DROPS, $slotRoll);
            $serial = $won->serial;

            $drop = $won->drop;
            self::assertNotNull($drop, $enemyId);
            self::assertSame(DropStatus::Waiting, $drop->status);
            $dropped = $armory->find($drop->itemId);
            self::assertNotNull($dropped);
            self::assertSame($faction, $dropped->faction, $enemyId);
            self::assertSame($slotRoll === self::WEAPON ? Slot::Weapon : Slot::Armor, $dropped->slot, $enemyId);
            self::assertSame(1, $dropped->tier, 'Tier 1 at level 1.');
            self::assertTrue($this->patrols()->latest($this->playerId)?->dropWaiting(), 'Stored with the patrol.');
            self::assertContains([0, 1], $this->dice->asked, 'Weapon or armor at even odds.');

            $this->gear()->takeDrop($this->playerId, $serial, $dropped->id, DropStatus::Left, 0, $this->now);
        }
        self::assertSame(9, $this->state()->patrolsLeft);
    }

    public function testEachRiskRollsItsOwnDropChance(): void
    {
        $serial = 0;
        foreach ([Risk::Quiet->value => 500, Risk::Patrol->value => 55, Risk::Hunt->value => 7] as $risk => $oneIn) {
            $won = $this->win($this->startFight(Risk::from($risk), 'recon-scout', $serial), self::NO_DROP);
            $serial = $won->serial;

            $asked = $this->dice->asked;
            self::assertSame([1, $oneIn], $asked[count($asked) - 1] ?? null, 'The last roll is the drop chance: ' . $risk);
            self::assertNull($won->drop, 'A 2 drops nothing.');
        }
    }

    public function testALossOrAFallBackNeverDropsAndNeverTakesGear(): void
    {
        $pistol = $this->give('makarov-pm');
        $this->states()->setHealth($this->playerId, 8, $this->now);
        $fight = $this->startFight(Risk::Patrol, 'motor-rifleman');

        // A miss, then the rifleman hits for 10: the player is down.
        $this->dice->then(94, 1, 100);
        $lost = $this->patrols()->move($this->playerId, 1, 0, Move::Attack, $this->now);

        self::assertSame(PatrolStatus::Lost, $lost->status);
        self::assertNull($lost->drop);
        self::assertSame(0, $this->dice->left(), 'No drop roll.');
        $state = $this->state();
        self::assertSame([$pistol], self::ids($state->inventory->pack), 'A loss takes only carried supplies.');
        self::assertSame(['farm-shotgun', 'canvas-work-coat'], [$state->inventory->worn(Slot::Weapon)?->item->id, $state->inventory->worn(Slot::Armor)?->item->id]);
        self::assertSame(0, $state->supplies);
        self::assertSame(3, $this->gearRows());
        self::assertNotNull($fight->fight);
    }

    public function testTheDropComesAtTheTierForTheLevelAfterTheWin(): void
    {
        // 395 XP is level 2. A Patrol win pays 15: level 3, where tier 2 comes in.
        $this->states()->setXp($this->playerId, 395, $this->now);

        $won = $this->win($this->startFight(Risk::Patrol, 'motor-rifleman'), self::DROPS, self::WEAPON);

        self::assertSame(3, $won->levelUp?->to);
        self::assertSame($this->armory()->drop(Faction::Russia, Slot::Weapon, 2)->id, $won->drop?->itemId);
    }

    public function testTheDevToolsCanMakeTheNextWinDrop(): void
    {
        $this->states()->setDropNextWin($this->playerId, true, $this->now);
        self::assertTrue($this->state()->dropNextWin);

        // No roll for the chance: only the slot.
        $won = $this->win($this->startFight(Risk::Quiet, 'recon-scout'), self::ARMOR);

        self::assertSame($this->armory()->drop(Faction::Russia, Slot::Armor, 1)->id, $won->drop?->itemId);
        self::assertFalse($this->state()->dropNextWin, 'Only the next win.');
        self::assertNotContains([1, 500], $this->dice->asked);
    }

    public function testADropWaitsAndNoPatrolStartsUntilThePlayerDealsWithIt(): void
    {
        $won = $this->win($this->startFight(Risk::Patrol, 'motor-rifleman'), self::DROPS, self::WEAPON);

        try {
            $this->patrols()->start($this->playerId, $won->serial, Risk::Patrol, $this->now);
            self::fail('A patrol must wait for the drop.');
        } catch (PatrolRefused $refused) {
            self::assertSame(Refusal::DropWaiting, $refused->refusal);
        }
        self::assertSame(14, $this->state()->patrolsLeft, 'No patrol used.');

        $this->gear()->takeDrop($this->playerId, $won->serial, 'makarov-pm', DropStatus::Packed, 0, $this->now);
        $this->startFight(Risk::Patrol, 'motor-rifleman', $won->serial);
        self::assertSame(13, $this->state()->patrolsLeft);
    }

    public function testADropOfAnItemTheGameNoLongerKnowsHoldsNothingUp(): void
    {
        $won = $this->win($this->startFight(Risk::Patrol, 'motor-rifleman'), self::DROPS, self::WEAPON);
        $this->db->execute('UPDATE patrols SET drop_item = ? WHERE player_id = ?', ['laser-rifle', $this->playerId]);

        $this->startFight(Risk::Patrol, 'motor-rifleman', $won->serial);
        self::assertSame(13, $this->state()->patrolsLeft);
    }

    public function testWearingADropPacksWhatWasWorn(): void
    {
        $won = $this->win($this->startFight(Risk::Patrol, 'motor-rifleman'), self::DROPS, self::ARMOR);
        $coat = $this->worn(Slot::Armor);

        $after = $this->gear()->takeDrop($this->playerId, $won->serial, 'gorka-suit', DropStatus::Worn, $coat->id, $this->now);

        self::assertSame('gorka-suit', $after->worn(Slot::Armor)?->item->id);
        self::assertSame([$coat->id], self::ids($after->pack));
        self::assertSame(DropStatus::Worn, $this->patrols()->latest($this->playerId)?->drop?->status);
        self::assertSame([12, 7], [$this->state()->stats->attack, $this->state()->stats->defense], 'The drop adds 1 more Defense.');
        self::assertStringContainsString('"action":"drop-worn","item":"gorka-suit","off":"canvas-work-coat","pack":1', $this->log());
    }

    public function testPackingOrLeavingADrop(): void
    {
        $first = $this->win($this->startFight(Risk::Patrol, 'motor-rifleman'), self::DROPS, self::WEAPON);
        $packed = $this->gear()->takeDrop($this->playerId, $first->serial, 'makarov-pm', DropStatus::Packed, 0, $this->now);
        self::assertSame(['makarov-pm'], self::itemIds($packed->pack));
        self::assertSame('farm-shotgun', $packed->worn(Slot::Weapon)?->item->id, 'What is worn stays.');
        self::assertSame(DropStatus::Packed, $this->patrols()->latest($this->playerId)?->drop?->status);

        $second = $this->win($this->startFight(Risk::Patrol, 'motor-rifleman', $first->serial), self::DROPS, self::WEAPON);
        $left = $this->gear()->takeDrop($this->playerId, $second->serial, 'makarov-pm', DropStatus::Left, 0, $this->now);
        self::assertSame(['makarov-pm'], self::itemIds($left->pack), 'Left behind: nothing new.');
        self::assertSame(DropStatus::Left, $this->patrols()->latest($this->playerId)?->drop?->status);
        self::assertSame(3, $this->gearRows());
    }

    public function testWithAFullPackTheDropWaitsUntilThePlayerLeavesSomething(): void
    {
        $rows = [];
        foreach (range(1, 10) as $item) {
            $rows[] = $this->give('makarov-pm');
        }
        $won = $this->win($this->startFight(Risk::Patrol, 'motor-rifleman'), self::DROPS, self::ARMOR);
        $coat = $this->worn(Slot::Armor);
        $before = $this->snapshot();

        $this->assertRefused(GearRefusal::PackFull, fn () => $this->gear()->takeDrop($this->playerId, $won->serial, 'gorka-suit', DropStatus::Packed, 0, $this->now));
        $this->assertRefused(GearRefusal::PackFull, fn () => $this->gear()->takeDrop($this->playerId, $won->serial, 'gorka-suit', DropStatus::Worn, $coat->id, $this->now), 'The coat would need room.');
        self::assertSame($before, $this->snapshot(), 'Nothing lost.');
        self::assertTrue($this->patrols()->latest($this->playerId)?->dropWaiting(), 'The drop still waits.');

        // Leave an item from the pack to make room, then pack the drop.
        $this->gear()->leave($this->playerId, $rows[0], 'makarov-pm', $this->now);
        $after = $this->gear()->takeDrop($this->playerId, $won->serial, 'gorka-suit', DropStatus::Packed, 0, $this->now);
        self::assertSame(10, $after->packCount());
        self::assertSame('gorka-suit', $after->pack[9]->item->id);
    }

    public function testWithAFullPackTheDropCanStillBeLeft(): void
    {
        foreach (range(1, 10) as $item) {
            $this->give('makarov-pm');
        }
        $won = $this->win($this->startFight(Risk::Patrol, 'motor-rifleman'), self::DROPS, self::ARMOR);

        $after = $this->gear()->takeDrop($this->playerId, $won->serial, 'gorka-suit', DropStatus::Left, 0, $this->now);

        self::assertSame(10, $after->packCount());
        self::assertFalse($this->patrols()->latest($this->playerId)?->dropWaiting());
    }

    public function testAResentOrStaleDropFormIsRefused(): void
    {
        $won = $this->win($this->startFight(Risk::Patrol, 'motor-rifleman'), self::DROPS, self::WEAPON);
        $shotgun = $this->worn(Slot::Weapon);

        foreach ([
            'Another patrol' => fn () => $this->gear()->takeDrop($this->playerId, $won->serial + 1, 'makarov-pm', DropStatus::Packed, 0, $this->now),
            'Another item' => fn () => $this->gear()->takeDrop($this->playerId, $won->serial, 'gorka-suit', DropStatus::Packed, 0, $this->now),
        ] as $case => $action) {
            $this->assertRefused(GearRefusal::DropStale, $action, $case);
        }
        $this->assertRefused(GearRefusal::GearStale, fn () => $this->gear()->takeDrop($this->playerId, $won->serial, 'makarov-pm', DropStatus::Worn, 0, $this->now), 'The page showed nothing worn.');
        self::assertSame(2, $this->gearRows());

        // Two tabs: one packs the drop, the other wears it, then the first is resent.
        $this->gear()->takeDrop($this->playerId, $won->serial, 'makarov-pm', DropStatus::Packed, 0, $this->now);
        $before = $this->snapshot();
        $this->assertRefused(GearRefusal::DropStale, fn () => $this->gear()->takeDrop($this->playerId, $won->serial, 'makarov-pm', DropStatus::Worn, $shotgun->id, $this->now));
        $this->assertRefused(GearRefusal::DropStale, fn () => $this->gear()->takeDrop($this->playerId, $won->serial, 'makarov-pm', DropStatus::Packed, 0, $this->now));
        self::assertSame($before, $this->snapshot());
        self::assertSame(3, $this->gearRows(), 'One drop, one item.');
    }

    public function testADropCanOnlyBeWornPackedOrLeft(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->gear()->takeDrop($this->playerId, 1, 'makarov-pm', DropStatus::Waiting, 0, $this->now);
    }

    // The dev tools -------------------------------------------------------------------------------

    public function testTheDevToolsGiveAnyItemAndEmptyThePack(): void
    {
        $given = $this->gear()->give($this->playerId, 'pkm', $this->now);
        self::assertSame(['pkm'], self::itemIds($given->pack), 'At any level.');
        $this->give('ifak');

        self::assertSame(2, $this->gear()->emptyPack($this->playerId, $this->now));
        self::assertSame([], $this->state()->inventory->pack);
        self::assertSame(2, $this->gearRows(), 'What is worn stays.');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('No item has the id "laser-rifle".');
        $this->gear()->give($this->playerId, 'laser-rifle', $this->now);
    }

    public function testDeletingAPlayerDeletesTheirGear(): void
    {
        $this->give('makarov-pm');
        self::assertSame(3, $this->gearRows());

        $this->db->execute('DELETE FROM players WHERE id = ?', [$this->playerId]);

        self::assertSame(0, $this->gearRows());
    }

    // Helpers -------------------------------------------------------------------------------------

    /**
     * Give the player an item with the dev tools. Returns its row id.
     */
    private function give(string $itemId): int
    {
        $pack = $this->gear()->give($this->playerId, $itemId, $this->now)->pack;
        $last = $pack[count($pack) - 1] ?? null;
        self::assertNotNull($last);
        self::assertSame($itemId, $last->item->id);

        return $last->id;
    }

    private function worn(Slot $slot): OwnedItem
    {
        $worn = $this->state()->inventory->worn($slot);
        self::assertNotNull($worn);

        return $worn;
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
    private function assertRefused(GearRefusal $refusal, \Closure $action, string $message = ''): void
    {
        try {
            $action();
            self::fail('Expected the refusal ' . $refusal->name . ($message === '' ? '' : ': ' . $message));
        } catch (GearRefused $refused) {
            self::assertSame($refusal, $refused->refusal, $message);
        }
    }

    /**
     * Every row the player owns, as [id, item, worn], for comparing before and after.
     *
     * @return list<array{int, string, string|null}>
     */
    private function snapshot(): array
    {
        return array_map(
            static fn (array $row): array => [Row::int($row, 'id'), Row::string($row, 'item_id'), Row::nullableString($row, 'worn')],
            $this->db->fetchAll('SELECT id, item_id, worn FROM player_gear WHERE player_id = ? ORDER BY id', [$this->playerId]),
        );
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

    private function state(): PlayerState
    {
        return $this->states()->current($this->playerId, $this->now);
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
