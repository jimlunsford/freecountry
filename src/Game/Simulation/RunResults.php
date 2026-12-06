<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Account\Background;

/**
 * Many simulated runs of one boss run, played one way at one level: how often each was won, where
 * the rest were lost, and what a run took.
 */
final class RunResults
{
    /**
     * @param array<int, int> $lostIn Losses by fight, from 0: the guards, then the boss.
     */
    public function __construct(
        public readonly string $run,
        public readonly int $level,
        public readonly RunPlay $play,
        public readonly ?Background $background,
        public readonly int $runs,
        public readonly int $wins,
        public readonly array $lostIn,
        public readonly int $healthLeft,
        public readonly int $bandages,
        public readonly int $rounds,
    ) {
    }

    /**
     * The share of runs won, from 0 to 1.
     */
    public function winRate(): float
    {
        return $this->runs > 0 ? $this->wins / $this->runs : 0.0;
    }

    /**
     * The share of runs lost in a fight, from 0 to 1.
     */
    public function lostRate(int $fight): float
    {
        return $this->runs > 0 ? ($this->lostIn[$fight] ?? 0) / $this->runs : 0.0;
    }

    /**
     * Health left after a win, in percent of full health, on average.
     */
    public function healthLeft(int $maxHealth): float
    {
        return $this->wins > 0 && $maxHealth > 0 ? 100 * $this->healthLeft / ($this->wins * $maxHealth) : 0.0;
    }

    /**
     * Bandages a run, on average.
     */
    public function bandagesPerRun(): float
    {
        return $this->runs > 0 ? $this->bandages / $this->runs : 0.0;
    }

    /**
     * Rounds a run, on average.
     */
    public function roundsPerRun(): float
    {
        return $this->runs > 0 ? $this->rounds / $this->runs : 0.0;
    }
}
