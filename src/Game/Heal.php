<?php

declare(strict_types=1);

namespace FreeCountry\Game;

/**
 * One heal at the aid station: the health it restores and what it costs, carried supplies first,
 * then stashed ones. HealingRules::aidStationHeal() works it out.
 */
final class Heal
{
    /**
     * @param int $health Health restored.
     * @param int $missing Health missing before the heal. More than $health when the supplies
     *     don't reach a full heal.
     * @param int $cost Supplies it costs in all.
     * @param int $fromCarried The part of the cost paid from carried supplies.
     * @param int $fromStash The part paid from the stash.
     */
    public function __construct(
        public readonly int $health,
        public readonly int $missing,
        public readonly int $cost,
        public readonly int $fromCarried,
        public readonly int $fromStash,
    ) {
    }

    /**
     * True when the heal restores some health but not all that is missing.
     */
    public function isPartial(): bool
    {
        return $this->health > 0 && $this->health < $this->missing;
    }
}
