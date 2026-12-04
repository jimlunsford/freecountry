<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

/**
 * The day simulator's results for one play style, totaled over every day.
 */
final class DayResults
{
    /**
     * @param int<1, max> $days
     * @param int $daysLost Days that ended in a lost fight.
     * @param int $suppliesEarned Supplies from wins and events, before anything is spent.
     * @param int $heals Full heals bought at the aid station.
     * @param int $healCost Supplies spent at the aid station.
     */
    public function __construct(
        public readonly PlayStyle $style,
        public readonly int $days,
        public readonly int $daysLost,
        public readonly int $patrols,
        public readonly int $fights,
        public readonly int $wins,
        public readonly int $events,
        public readonly int $xp,
        public readonly int $suppliesEarned,
        public readonly int $heals,
        public readonly int $healCost,
        public readonly int $bandages,
    ) {
    }

    /**
     * Days lost as a fraction of days, 0 to 1.
     */
    public function lossRate(): float
    {
        return $this->daysLost / $this->days;
    }

    /**
     * A total, as an average for one day.
     */
    public function perDay(int $total): float
    {
        return $total / $this->days;
    }
}
