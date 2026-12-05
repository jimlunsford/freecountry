<?php

declare(strict_types=1);

namespace FreeCountry\Game;

use FreeCountry\Account\Background;
use FreeCountry\Game\Combat\Fighter;
use FreeCountry\Game\Gear\KitKind;
use FreeCountry\Game\Gear\Loadout;

/**
 * A player's numbers: their level, full health, and Attack and Defense with what they wear, their
 * background's fight bonuses and their kit's. PlayerRules works them out.
 */
final class PlayerStats
{
    /**
     * @param int $damagePercent How much more damage their hits do: the veteran's bonus.
     * @param int $damageTakenPercent How much less damage hits on them do: the firefighter's bonus.
     * @param int $firstMovePercent In how many fights, in percent, they move first: the cop's bonus.
     * @param Background|null $background Null for none, as in the simulators.
     * @param Loadout $loadout What they wear. Attack and Defense include it.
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
        public readonly Loadout $loadout = new Loadout(),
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
            $this->loadout->kitBonus(KitKind::Scope),
            $this->loadout->kitBonus(KitKind::TraumaKit),
            $this->loadout->kitBonus(KitKind::Insert),
        );
    }

    /**
     * Attack without the weapon: the base and what the levels add.
     */
    public function baseAttack(): int
    {
        return $this->attack - $this->loadout->attack();
    }

    /**
     * Defense without the armor: the base and what the levels add.
     */
    public function baseDefense(): int
    {
        return $this->defense - $this->loadout->defense();
    }
}
