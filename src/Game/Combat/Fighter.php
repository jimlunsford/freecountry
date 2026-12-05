<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

/**
 * The player's side of a fight: health, carried supplies for bandages, Attack and Defense, the
 * level enemies grow with, the background's fight bonuses and the kit's.
 */
final class Fighter
{
    /**
     * @param int $damagePercent How much more damage the player's hits do, in percent: the veteran's bonus.
     * @param int $damageTakenPercent How much less damage hits on the player do, in percent: the
     *     firefighter's bonus.
     * @param int $firstMovePercent In how many fights, in percent, the player moves first: the
     *     cop's bonus. The enemy doesn't act in round one.
     * @param int $aimDamageBonus How much more an aimed shot's extra damage is, in percent: the scope.
     * @param int $bandageHealBonus How much more a Bandage heals, in percent of full health: the
     *     trauma kit.
     * @param int $coverDefenseBonus How much more Defense Take cover gives: the plate carrier insert.
     */
    public function __construct(
        public readonly int $health,
        public readonly int $maxHealth,
        public readonly int $supplies,
        public readonly int $attack,
        public readonly int $defense,
        public readonly int $level = 1,
        public readonly int $damagePercent = 0,
        public readonly int $damageTakenPercent = 0,
        public readonly int $firstMovePercent = 0,
        public readonly int $aimDamageBonus = 0,
        public readonly int $bandageHealBonus = 0,
        public readonly int $coverDefenseBonus = 0,
    ) {
    }

    public function with(int $health, int $supplies): self
    {
        return new self(
            $health,
            $this->maxHealth,
            $supplies,
            $this->attack,
            $this->defense,
            $this->level,
            $this->damagePercent,
            $this->damageTakenPercent,
            $this->firstMovePercent,
            $this->aimDamageBonus,
            $this->bandageHealBonus,
            $this->coverDefenseBonus,
        );
    }
}
