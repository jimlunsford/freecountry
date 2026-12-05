<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Account\Background;

/**
 * The day simulator's results for one play style at one level, totaled over every day.
 */
final class DayResults
{
    /**
     * @param int<1, max> $days
     * @param int $daysLost Days that ended in a lost fight.
     * @param int $suppliesEarned Supplies from wins and events, before anything is spent.
     * @param int $heals Heals bought at the aid station, partial ones included.
     * @param int $healCost Supplies spent at the aid station.
     * @param int $bandageCost Supplies spent on bandages.
     * @param int $suppliesLost Carried supplies taken by losses and by events.
     * @param int $carriedAtEnd Supplies carried at the end of each day, added up.
     * @param int $stashGrowth How much the stash grew over every day, added up. Days start with the
     *     stash the day before ended with.
     * @param int $level The level played at.
     * @param Background|null $background The background played, or null for none.
     * @param int $tier The tier of the weapon worn. 0 is no weapon.
     * @param int $rounds Rounds played, over every fight.
     * @param int $firstMoves Fights the player moved first in: the cop's bonus.
     * @param float $drops The drops the player would have found: each win's drop chance, added up.
     */
    public function __construct(
        public readonly PlayStyle $style,
        public readonly Sittings $sittings,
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
        public readonly int $bandageCost,
        public readonly int $suppliesLost,
        public readonly int $carriedAtEnd,
        public readonly int $stashGrowth,
        public readonly int $level = 1,
        public readonly ?Background $background = null,
        public readonly int $tier = 1,
        public readonly int $rounds = 0,
        public readonly int $firstMoves = 0,
        public readonly float $drops = 0.0,
    ) {
    }

    /**
     * Runs added together, as one run of all their days: the backgrounds' table adds up each
     * background's levels this way. The style, sittings, level, background and tier are the first
     * run's.
     *
     * @param non-empty-list<self> $runs
     */
    public static function combine(array $runs): self
    {
        $first = $runs[0];
        $sum = static fn (\Closure $field): int => array_sum(array_map($field, $runs));

        return new self(
            $first->style,
            $first->sittings,
            max(1, $sum(static fn (self $run): int => $run->days)),
            $sum(static fn (self $run): int => $run->daysLost),
            $sum(static fn (self $run): int => $run->patrols),
            $sum(static fn (self $run): int => $run->fights),
            $sum(static fn (self $run): int => $run->wins),
            $sum(static fn (self $run): int => $run->events),
            $sum(static fn (self $run): int => $run->xp),
            $sum(static fn (self $run): int => $run->suppliesEarned),
            $sum(static fn (self $run): int => $run->heals),
            $sum(static fn (self $run): int => $run->healCost),
            $sum(static fn (self $run): int => $run->bandages),
            $sum(static fn (self $run): int => $run->bandageCost),
            $sum(static fn (self $run): int => $run->suppliesLost),
            $sum(static fn (self $run): int => $run->carriedAtEnd),
            $sum(static fn (self $run): int => $run->stashGrowth),
            $first->level,
            $first->background,
            $first->tier,
            $sum(static fn (self $run): int => $run->rounds),
            $sum(static fn (self $run): int => $run->firstMoves),
            array_sum(array_map(static fn (self $run): float => $run->drops, $runs)),
        );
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

    /**
     * Supplies kept a day: what was earned, less what heals, bandages, events and losses took.
     */
    public function keptPerDay(): float
    {
        return $this->perDay($this->suppliesEarned - $this->healCost - $this->bandageCost - $this->suppliesLost);
    }

    /**
     * Average rounds a fight, as the careful player plays them.
     */
    public function roundsPerFight(): float
    {
        return $this->fights > 0 ? $this->rounds / $this->fights : 0.0;
    }
}
