<?php

declare(strict_types=1);

namespace FreeCountry\Game;

use FreeCountry\Account\Background;
use FreeCountry\Game\Combat\Fighter;
use FreeCountry\Game\Gear\Loadout;

/**
 * A player's numbers: their level, full health, and Attack and Defense with what they wear, and
 * their background's fight bonuses. PlayerRules works them out.
 */
final class PlayerStats
{
    /**
     * @param int $damagePercent How much more damage their hits do: the veteran's bonus.
     * @param int $damageTakenPercent How much less damage hits on them do: the firefighter's bonus.
     * @param int $firstMovePercent In how many fights, in percent, they move first: the cop's bonus.
     * @param Background|null $background Null for none, as in the simulators.
     * @param int $mark The XP that reaches this level.
     * @param int|null $nextMark The XP that reaches the next level, or null at the top level.
     */
    public function __construct(
        public readonly int $level,
        public readonly int $maxHealth,
        public readonly int $attack,
        public readonly int $defense,
        public readonly int $damagePercent = 0,
        public readonly int $damageTakenPercent = 0,
        public readonly int $firstMovePercent = 0,
        public readonly ?Background $background = null,
        public readonly ?Loadout $loadout = null,
        public readonly int $mark = 0,
        public readonly ?int $nextMark = null,
    ) {
    }

    /**
     * The player's side of a fight, with this much health and these supplies carried.
     */
    public function fighter(int $health, int $supplies): Fighter
    {
        return new Fighter(
            $health,
            $this->maxHealth,
            $supplies,
            $this->attack,
            $this->defense,
            $this->level,
            $this->damagePercent,
            $this->damageTakenPercent,
            $this->firstMovePercent,
        );
    }
}
