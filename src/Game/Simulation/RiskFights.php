<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Game\Patrol\Risk;

/**
 * The fight simulator's results for one risk: each enemy's results, weighed by how often a patrol
 * at the risk meets it.
 */
final class RiskFights
{
    /**
     * @param float $winRate Wins as a fraction of fights, 0 to 1.
     * @param float $rounds Average rounds a fight.
     * @param float $healthLost Average health lost a fight.
     * @param float $xpPerWin Average XP a win pays.
     * @param float $suppliesPerWin Average supplies a win pays.
     * @param float $shareLost Average health lost a fight, as a share of full health, 0 to 1.
     */
    public function __construct(
        public readonly Risk $risk,
        public readonly float $winRate,
        public readonly float $rounds,
        public readonly float $healthLost,
        public readonly float $xpPerWin,
        public readonly float $suppliesPerWin,
        public readonly float $shareLost = 0.0,
    ) {
    }
}
