<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\GearItem;
use FreeCountry\Game\Gear\KitKind;
use FreeCountry\Game\Gear\Loadout;

/**
 * What the simulators' careful player wears at a level (decision 44): Dutch's weapon and armor for
 * the level, and the best kit for it. The targets assume it. Drops are a prize on top.
 *
 * The best kit is the newest grade the level can wear, and among grades that come in at the same
 * level, the kind first in KIT_ORDER: a scope 1 at levels 1 and 2, an insert 1 at 3 and 4, a
 * scope 2 at 5 and 6, an insert 2 at 7 and 8, and a scope 3 at 9 and 10. Measured kind by kind at
 * every level (docs/decisions.md, Phase 3, prompt 3), it is the kit that does the most for a
 * careful Patrol player, or within a point of it, at every level. A hunter does about 3 points
 * better with a scope 2 than with an insert 2 at levels 7 and 8.
 */
final class CarefulGear
{
    /** Among kit grades that come in at the same level, the careful player picks the first kind here. */
    public const KIT_ORDER = [KitKind::Scope, KitKind::Insert, KitKind::TraumaKit, KitKind::Radio];

    /**
     * The best kit for a level, or null when no kit grade comes in by then.
     */
    public static function kit(Armory $armory, int $level): ?GearItem
    {
        $rules = $armory->rules();
        $best = null;
        foreach (self::KIT_ORDER as $kind) {
            for ($grade = $rules->grades($kind); $grade >= 1; $grade--) {
                $gradeLevel = $rules->gradeLevel($kind, $grade);
                if ($gradeLevel > $level) {
                    continue;
                }
                // A later kind in the order wins only with a newer grade.
                if ($best === null || $gradeLevel > $best->level) {
                    $best = $armory->kit($kind, $grade);
                }
                break;
            }
        }

        return $best;
    }

    /**
     * The levels the best kit changes at, lowest first: 1, 3, 5, 7 and 9.
     *
     * @return list<int>
     */
    public static function kitLevels(Armory $armory): array
    {
        $levels = [];
        $before = null;
        for ($level = 1; $level <= $armory->rules()->maxLevel; $level++) {
            $kit = self::kit($armory, $level);
            if ($kit !== null && $kit->id !== $before?->id) {
                $levels[] = $level;
            }
            $before = $kit;
        }

        return $levels;
    }

    /**
     * Dutch's weapon and armor for the level, and the best kit for it.
     */
    public static function loadout(Armory $armory, int $level): Loadout
    {
        $loadout = $armory->dutchLoadout($level);
        $kit = self::kit($armory, $level);

        return $kit === null ? $loadout : $loadout->with($kit);
    }
}
