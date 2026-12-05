<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Game\PlayerStats;

/**
 * The day simulator's player as they play: their numbers, health, XP, supplies carried and stashed,
 * the drops they would have found, and in a career what they bought, sold and wore when. It
 * changes as they go.
 */
final class SimulatedPlayer
{
    public int $health;

    public int $xp = 0;

    public int $stashed = 0;

    /** The day being played, counted from 1. */
    public int $day = 0;

    /** @var array<int, float> Drops they would have found, keyed by tier: each win adds its drop chance. */
    public array $drops = [];

    /** @var array<int, int> The day they first wore each tier's weapon or better, keyed by tier. */
    public array $weaponDays = [];

    /** @var array<int, int> The day they first wore each tier's armor or better, keyed by tier. */
    public array $armorDays = [];

    /** @var array<int, int> The day they first wore each kit level's best kit or a newer one, keyed by level. */
    public array $kitDays = [];

    /** Supplies spent at Dutch's. */
    public int $spent = 0;

    /** Supplies Dutch paid them. */
    public int $sold = 0;

    /** Items bought at Dutch's. */
    public int $bought = 0;

    /** Drops they wore. */
    public int $dropsWorn = 0;

    /** Drops they sold. */
    public int $dropsSold = 0;

    /** True in a career where a win can drop gear for them to wear or sell. */
    public bool $findsDrops = false;

    public function __construct(
        public PlayerStats $stats,
        public int $carried,
    ) {
        $this->health = $stats->maxHealth;
    }
}
