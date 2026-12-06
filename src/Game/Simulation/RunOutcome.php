<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Game\Board\Tally;

/**
 * How one simulated boss run ended: won, or lost in which fight, and what the player had left.
 */
final class RunOutcome
{
    /**
     * @param int|null $lostIn The fight the run was lost in, from 0: the guards, then the boss. Null
     *     for a win.
     * @param list<Tally> $tallies What each fight did, for the board, in order.
     */
    public function __construct(
        public readonly ?int $lostIn,
        public readonly int $health,
        public readonly int $carried,
        public readonly int $bandages,
        public readonly int $rounds,
        public readonly array $tallies,
    ) {
    }

    public function won(): bool
    {
        return $this->lostIn === null;
    }
}
