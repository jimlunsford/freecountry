<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Game\PlayerStats;

/**
 * The day simulator's player as they play: their numbers, health, XP, supplies carried and stashed,
 * and the drops they would have found. It changes as they go.
 */
final class SimulatedPlayer
{
    public int $health;

    public int $xp = 0;

    public int $stashed = 0;

    /** @var array<int, float> Drops they would have found, keyed by tier: each win adds its drop chance. */
    public array $drops = [];

    public function __construct(
        public PlayerStats $stats,
        public int $carried,
    ) {
        $this->health = $stats->maxHealth;
    }
}
