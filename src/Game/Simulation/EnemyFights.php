<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Game\Combat\EnemyStats;
use FreeCountry\Game\Enemy;

/**
 * The fight simulator's results for one enemy.
 */
final class EnemyFights
{
    /**
     * @param int<1, max> $fights
     * @param int $rounds Rounds played, over every fight.
     * @param int $healthLost Health lost, over every fight. A lost fight loses all of it.
     * @param int $maxHealth The player's full health in these fights.
     */
    public function __construct(
        public readonly Enemy $enemy,
        public readonly EnemyStats $stats,
        public readonly int $fights,
        public readonly int $wins,
        public readonly int $rounds,
        public readonly int $healthLost,
        public readonly int $maxHealth = 100,
    ) {
    }

    /**
     * Wins as a fraction of fights, 0 to 1.
     */
    public function winRate(): float
    {
        return $this->wins / $this->fights;
    }

    public function averageRounds(): float
    {
        return $this->rounds / $this->fights;
    }

    public function averageHealthLost(): float
    {
        return $this->healthLost / $this->fights;
    }

    /**
     * Health lost a fight as a share of full health, 0 to 1.
     */
    public function shareLost(): float
    {
        return $this->averageHealthLost() / max(1, $this->maxHealth);
    }
}
