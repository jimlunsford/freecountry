<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Account\Background;

/**
 * One simulated career: the day the player reached each level, counted from day 1, the drops they
 * would have found in each tier, and what they did at Dutch's.
 */
final class Career
{
    /**
     * @param array<int, int> $reached The day each level was reached, keyed by level. Level 1 is
     *     day 0, the start. A level not reached in time is left out.
     * @param int $days Days played.
     * @param int $xp XP earned over every day.
     * @param int $daysLost Days that ended in a lost fight.
     * @param array<int, float> $drops The drops the player would have found in each tier, keyed by
     *     tier: each win's drop chance, added up.
     * @param array<int, int> $weaponDays The day they first wore each tier's weapon or better,
     *     keyed by tier. Tier 1 is day 0, the starting gear. A tier not reached is left out.
     * @param array<int, int> $armorDays The same for armor.
     * @param array<int, int> $kitDays The day they first wore the best kit for each level it
     *     changes at, or a newer one, keyed by that level.
     * @param int $spent Supplies spent at Dutch's.
     * @param int $sold Supplies Dutch paid them, for drops and for what came off.
     * @param int $bought Items bought.
     * @param int $dropsWorn Drops worn.
     * @param int $dropsSold Drops sold.
     * @param int $kept Supplies earned, less what heals, bandages, events and losses took.
     */
    public function __construct(
        public readonly PlayStyle $style,
        public readonly ?Background $background,
        public readonly array $reached,
        public readonly int $days,
        public readonly int $xp,
        public readonly int $daysLost,
        public readonly array $drops = [],
        public readonly array $weaponDays = [],
        public readonly array $armorDays = [],
        public readonly array $kitDays = [],
        public readonly int $spent = 0,
        public readonly int $sold = 0,
        public readonly int $bought = 0,
        public readonly int $dropsWorn = 0,
        public readonly int $dropsSold = 0,
        public readonly int $kept = 0,
    ) {
    }
}
