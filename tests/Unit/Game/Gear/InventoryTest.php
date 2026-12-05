<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Gear;

use FreeCountry\Game\Faction;
use FreeCountry\Game\Gear\GearItem;
use FreeCountry\Game\Gear\Inventory;
use FreeCountry\Game\Gear\KitKind;
use FreeCountry\Game\Gear\Loadout;
use FreeCountry\Game\Gear\OwnedItem;
use FreeCountry\Game\Gear\Slot;
use PHPUnit\Framework\TestCase;

/**
 * What a player owns (Inventory) and what they fight wearing (Loadout), without the database.
 */
final class InventoryTest extends TestCase
{
    public function testWornItemsMakeTheLoadoutAndTheRestIsThePack(): void
    {
        $inventory = new Inventory([
            new OwnedItem(1, self::rifle(), true),
            new OwnedItem(2, self::coat(), true),
            new OwnedItem(3, self::pistol(), false),
            new OwnedItem(4, self::scope(), false),
            new OwnedItem(5, self::pistol(), false),
        ], 3);

        self::assertSame(1, $inventory->worn(Slot::Weapon)?->id);
        self::assertSame(2, $inventory->worn(Slot::Armor)?->id);
        self::assertNull($inventory->worn(Slot::Kit));
        self::assertSame([3, 4, 5], array_map(static fn (OwnedItem $owned): int => $owned->id, $inventory->pack), 'Oldest first.');
        self::assertSame([3, 5], array_map(static fn (OwnedItem $owned): int => $owned->id, $inventory->packFor(Slot::Weapon)));
        self::assertSame([], $inventory->packFor(Slot::Armor));
        self::assertSame(3, $inventory->packCount());
        self::assertTrue($inventory->packFull(), '3 of 3.');
        self::assertSame(4, $inventory->find(4)?->id);
        self::assertTrue($inventory->find(2)->worn ?? false, 'Find looks at worn items too.');
        self::assertNull($inventory->find(9));

        $loadout = $inventory->loadout();
        self::assertSame([8, 3], [$loadout->attack(), $loadout->defense()]);
        self::assertNull($loadout->kit);
    }

    public function testAPackWithRoomIsNotFull(): void
    {
        $inventory = new Inventory([new OwnedItem(1, self::pistol(), false)], 10);

        self::assertFalse($inventory->packFull());
        self::assertTrue(Inventory::none()->packFull(), 'No pack has no room.');
    }

    public function testALoadoutAddsItsWeaponsAttackItsArmorsDefenseAndItsKitsBonus(): void
    {
        $loadout = new Loadout(self::rifle(), self::coat(), self::scope());

        self::assertSame([8, 3], [$loadout->attack(), $loadout->defense()]);
        self::assertSame(50, $loadout->kitBonus(KitKind::Scope));
        self::assertSame(0, $loadout->kitBonus(KitKind::Radio), 'Only its own kind.');
        self::assertSame([0, 0, 0], [Loadout::none()->attack(), Loadout::none()->defense(), Loadout::none()->kitBonus(KitKind::Scope)]);
        self::assertSame('coat', $loadout->in(Slot::Armor)?->id);
    }

    public function testWithSwapsOneSlotAndKeepsTheRest(): void
    {
        $loadout = new Loadout(self::rifle(), self::coat());
        $swapped = $loadout->with(self::pistol());

        self::assertSame('pistol', $swapped->weapon?->id);
        self::assertSame('coat', $swapped->armor?->id);
        self::assertSame('rifle', $loadout->weapon?->id, 'The old loadout is unchanged.');
        self::assertSame('scope', $swapped->with(self::scope())->kit?->id);
    }

    public function testAnItemOnlyGoesInItsOwnSlot(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('coat is armor, not weapon.');

        new Loadout(self::coat());
    }

    private static function rifle(): GearItem
    {
        return new GearItem('rifle', 'dutch-weapons', Slot::Weapon, 3, attack: 8, tier: 2);
    }

    private static function pistol(): GearItem
    {
        return new GearItem('pistol', 'drops-russia', Slot::Weapon, 1, attack: 8, tier: 1, faction: Faction::Russia);
    }

    private static function coat(): GearItem
    {
        return new GearItem('coat', 'dutch-armor', Slot::Armor, 1, defense: 3, tier: 1);
    }

    private static function scope(): GearItem
    {
        return new GearItem('scope', 'kit-scope', Slot::Kit, 1, kit: KitKind::Scope, grade: 1, kitBonus: 50);
    }
}
