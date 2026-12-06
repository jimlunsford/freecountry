<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Gear;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Faction;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\GearRules;
use FreeCountry\Game\Gear\KitKind;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\PlayerRules;
use FreeCountry\Support\SettingsException;
use PHPUnit\Framework\TestCase;

/**
 * Every gear item with its numbers: config/gear.php with the gear section of config/balance.php.
 */
final class ArmoryTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    /**
     * What the gear stand-in gave a player at each level, before real gear: Dutch's tier for the
     * level, a new one every 2 levels. [weapon's Attack, armor's Defense], from Phase 3, prompt 1.
     */
    private const STAND_IN = [
        1 => [7, 3], 2 => [7, 3],
        3 => [8, 4], 4 => [8, 4],
        5 => [9, 5], 6 => [9, 5],
        7 => [10, 6], 8 => [10, 6],
        9 => [11, 7], 10 => [11, 7],
    ];

    /**
     * Each level's Attack and Defense with the stand-in, from prompt 1's levels table.
     */
    private const STAND_IN_STATS = [
        1 => [12, 6], 2 => [13, 7], 3 => [15, 9], 4 => [16, 10], 5 => [18, 12],
        6 => [19, 13], 7 => [21, 15], 8 => [22, 16], 9 => [24, 18], 10 => [25, 19],
    ];

    public function testDutchsGearForEachLevelAddsExactlyWhatTheStandInGave(): void
    {
        $armory = self::armory();
        $rules = PlayerRules::fromBalance(self::balance());

        foreach (self::STAND_IN as $level => [$attack, $defense]) {
            $loadout = $armory->dutchLoadout($level);
            self::assertSame([$attack, $defense], [$loadout->attack(), $loadout->defense()], "Level {$level}");
            self::assertNull($loadout->kit, 'No kit.');
            self::assertNull($loadout->weapon?->faction, "Dutch's own.");

            $stats = $rules->stats($level, null, $loadout);
            self::assertSame(self::STAND_IN_STATS[$level], [$stats->attack, $stats->defense], "Level {$level}: prompt 1's tables still hold.");
        }
    }

    public function testAnItemsLevelIsItsTiersLevel(): void
    {
        $armory = self::armory();

        foreach ([1 => 1, 2 => 3, 3 => 5, 4 => 7, 5 => 9] as $tier => $level) {
            self::assertSame($level, $armory->dutch(Slot::Weapon, $tier)->level);
            self::assertSame($level, $armory->dutch(Slot::Armor, $tier)->level);
            foreach (Faction::cases() as $faction) {
                self::assertSame($level, $armory->drop($faction, Slot::Weapon, $tier)->level, $faction->value);
            }
        }
        self::assertTrue($armory->dutch(Slot::Weapon, 2)->wearableAt(3));
        self::assertFalse($armory->dutch(Slot::Weapon, 2)->wearableAt(2), 'Tier 2 needs level 3.');
    }

    public function testEverySidesDropAddsTheDropBonusOverDutchsPiece(): void
    {
        $armory = self::armory();
        $bonus = $armory->rules()->dropBonus;
        self::assertSame(1, $bonus);

        foreach (range(1, 5) as $tier) {
            $weapon = $armory->dutch(Slot::Weapon, $tier);
            $armor = $armory->dutch(Slot::Armor, $tier);
            foreach (Faction::cases() as $faction) {
                $dropWeapon = $armory->drop($faction, Slot::Weapon, $tier);
                $dropArmor = $armory->drop($faction, Slot::Armor, $tier);

                self::assertSame([$weapon->attack + $bonus, 0], [$dropWeapon->attack, $dropWeapon->defense], "{$faction->value} tier {$tier}");
                self::assertSame([0, $armor->defense + $bonus], [$dropArmor->attack, $dropArmor->defense], "{$faction->value} tier {$tier}");
                self::assertSame([$faction, $tier, Slot::Weapon], [$dropWeapon->faction, $dropWeapon->tier, $dropWeapon->slot]);
                self::assertSame('drops-' . $faction->value, $dropWeapon->file);
                self::assertTrue($dropWeapon->isDrop());
            }
        }
        self::assertFalse($armory->dutch(Slot::Weapon, 1)->isDrop());
    }

    public function testTheItemsAreTheOnesInConfigGear(): void
    {
        $armory = self::armory();

        self::assertCount(2 * 5 + 2 * 5 * 6 + 11 + 2, $armory->items(), "Dutch's 10, the sides' 60, 11 kit grades and the 2 pieces of boss gear.");
        self::assertSame([...array_keys(Catalog::load(self::ROOT . '/config')->gearItems()), 'bakalar-weapon', 'city-hall-armor'], array_keys($armory->items()));
        self::assertSame('farm-shotgun', $armory->dutch(Slot::Weapon, 1)->id);
        self::assertSame('canvas-work-coat', $armory->dutch(Slot::Armor, 1)->id);
        self::assertSame('m4-carbine', $armory->dutch(Slot::Weapon, 5)->id);
        self::assertSame('makarov-pm', $armory->drop(Faction::Russia, Slot::Weapon, 1)->id);
        self::assertSame('breachers-armor', $armory->drop(Faction::LaLlave, Slot::Armor, 5)->id);
        self::assertSame($armory->dutch(Slot::Armor, 3), $armory->find('soft-vest'));
        self::assertNull($armory->find('no-such-item'));
    }

    public function testTheBossGearHasItsOwnNumbers(): void
    {
        $armory = self::armory();
        $weapon = $armory->find('bakalar-weapon');
        $armor = $armory->find('city-hall-armor');
        self::assertNotNull($weapon);
        self::assertNotNull($armor);

        // Bakalar's weapon: a tier 5 drop's numbers, wearable at level 8 (decision 51).
        $drop = $armory->drop(Faction::Russia, Slot::Weapon, 5);
        self::assertSame([Slot::Weapon, 8, $drop->attack, 0, null, null], [$weapon->slot, $weapon->level, $weapon->attack, $weapon->defense, $weapon->tier, $weapon->faction]);
        self::assertTrue($weapon->isBoss());
        self::assertFalse($weapon->isDrop());
        self::assertSame('boss-gear', $weapon->file);

        // City Hall's armor: the best armor in Columbus, above any tier 5 drop, at level 10.
        $best = max(array_map(static fn (Faction $faction): int => $armory->drop($faction, Slot::Armor, 5)->defense, Faction::cases()));
        self::assertSame([Slot::Armor, 10, 0], [$armor->slot, $armor->level, $armor->attack]);
        self::assertGreaterThan($best, $armor->defense);
        self::assertTrue($armor->isBoss());
        self::assertFalse($armory->dutch(Slot::Armor, 5)->isBoss());
        self::assertFalse($drop->isBoss());
    }

    public function testEveryKitGradeIsAnItemWithItsLevelAndNumber(): void
    {
        $armory = self::armory();

        foreach ([
            [KitKind::Scope, 1, 'red-dot-sight', 1, 50],
            [KitKind::Scope, 3, 'combat-optic', 9, 90],
            [KitKind::TraumaKit, 2, 'trauma-kit', 5, 2],
            [KitKind::Insert, 1, 'steel-insert', 3, 1],
            [KitKind::Insert, 2, 'ceramic-insert', 7, 2],
            [KitKind::Radio, 3, 'prc-152', 9, 15],
        ] as [$kind, $grade, $id, $level, $bonus]) {
            $item = $armory->kit($kind, $grade);
            // A plate carrier insert adds its number to Defense, as armor does.
            $defense = $kind === KitKind::Insert ? $bonus : 0;
            self::assertSame([$id, Slot::Kit, $level, $bonus, 0, $defense], [$item->id, $item->slot, $item->level, $item->kitBonus, $item->attack, $item->defense]);
            self::assertSame([$kind, $grade], [$item->kit, $item->grade]);
            self::assertSame($bonus, $armory->dutchLoadout(9)->with($item)->kitBonus($kind), 'Worn, it adds its number to its move.');
        }
    }

    public function testAnItemThatDoesNotExistIsAMistake(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("No item is China's tier 6 weapon.");

        self::armory()->drop(Faction::China, Slot::Weapon, 6);
    }

    public function testConfigGearAndTheBalanceFileMustMatch(): void
    {
        $catalog = Catalog::load(self::ROOT . '/config');
        $real = GearRules::fromBalance(self::balance());

        // One tier fewer: every tier 5 item is past the last tier. One insert grade more: no item is it.
        $tiers = [];
        foreach (range(1, 4) as $tier) {
            $tiers[] = ['level' => $real->tierLevel($tier), 'attack' => $real->tierAttack($tier), 'defense' => $real->tierDefense($tier)];
        }
        $kit = [];
        foreach (KitKind::cases() as $kind) {
            foreach (range(1, $real->grades($kind)) as $grade) {
                $kit[$kind->value][] = ['level' => $real->gradeLevel($kind, $grade), 'bonus' => $real->gradeBonus($kind, $grade)];
            }
        }
        $kit['insert'][] = ['level' => 9, 'bonus' => 15];

        try {
            Armory::build(new GearRules($tiers, 1, 10, $kit, ['quiet' => 500, 'patrol' => 55, 'hunt' => 7], 10), $catalog);
            self::fail('A mismatch must be refused.');
        } catch (SettingsException $exception) {
            $message = $exception->getMessage();
        }

        foreach ([
            "config/gear.php and the gear numbers in config/balance.php don't match:",
            'm4-carbine is tier 5, but gear.tiers has 4.',
            'breachers-armor is tier 5, but gear.tiers has 4.',
            'No item is the plate carrier insert, grade 3.',
        ] as $expected) {
            self::assertStringContainsString($expected, $message);
        }
    }

    private static function armory(): Armory
    {
        return Armory::fromBalance(self::balance(), Catalog::load(self::ROOT . '/config'));
    }

    private static function balance(): Balance
    {
        return Balance::load(self::ROOT . '/config/balance.php');
    }
}
