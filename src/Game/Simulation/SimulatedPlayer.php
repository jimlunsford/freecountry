<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Game\PlayerStats;

/**
 * The day simulator's player as they play: their numbers, health, XP, and supplies carried and
 * stashed. It changes as they go.
 */
final class SimulatedPlayer
{
    public int $health;

    public int $xp = 0;

    public int $stashed = 0;

    public function __construct(
        public PlayerStats $stats,
        public int $carried,
    ) {
        $this->health = $stats->maxHealth;
    }
}
