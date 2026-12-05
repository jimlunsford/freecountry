<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Account\Background;

/**
 * One simulated career: the day the player reached each level, counted from day 1, and the drops
 * they would have found in each tier.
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
     */
    public function __construct(
        public readonly PlayStyle $style,
        public readonly ?Background $background,
        public readonly array $reached,
        public readonly int $days,
        public readonly int $xp,
        public readonly int $daysLost,
        public readonly array $drops = [],
    ) {
    }
}
