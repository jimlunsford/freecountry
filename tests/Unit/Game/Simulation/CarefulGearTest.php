<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Simulation;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\Simulation\CarefulGear;
use PHPUnit\Framework\TestCase;

/**
 * What the simulators' careful player wears (decision 44): Dutch's weapon and armor for the level
 * and the best kit for it.
 */
final class CarefulGearTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    public function testTheBestKitIsTheNewestGradeTheLevelCanWear(): void
    {
        $armory = self::armory();
        $kit = [];
        foreach (range(1, 10) as $level) {
            $kit[$level] = CarefulGear::kit($armory, $level)?->id;
        }

        self::assertSame([
            1 => 'red-dot-sight', 2 => 'red-dot-sight',
            3 => 'steel-insert', 4 => 'steel-insert',
            5 => 'hunting-scope', 6 => 'hunting-scope',
            7 => 'ceramic-insert', 8 => 'ceramic-insert',
            9 => 'combat-optic', 10 => 'combat-optic',
        ], $kit);
        self::assertSame([1, 3, 5, 7, 9], CarefulGear::kitLevels($armory));
    }

    public function testTheLoadoutIsDutchsTierWithTheBestKit(): void
    {
        $armory = self::armory();
        foreach (range(1, 10) as $level) {
            $loadout = CarefulGear::loadout($armory, $level);
            $tier = $armory->rules()->tier($level);

            self::assertSame($armory->dutch(Slot::Weapon, $tier), $loadout->weapon, "Level {$level}");
            self::assertSame($armory->dutch(Slot::Armor, $tier), $loadout->armor, "Level {$level}");
            self::assertSame(CarefulGear::kit($armory, $level), $loadout->kit, "Level {$level}");
        }
    }

    private static function armory(): Armory
    {
        return Armory::fromBalance(Balance::load(self::ROOT . '/config/balance.php'), Catalog::load(self::ROOT . '/config'));
    }
}
