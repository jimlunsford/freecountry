<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Account\Background;

/**
 * The career simulator's results for one play style: the average day each level is reached, and
 * the drops a career finds in each tier.
 */
final class CareerResults
{
    /**
     * @param int<1, max> $careers
     * @param array<int, float> $averageDay The average day each level was reached, keyed by level,
     *     over the careers that reached it. Level 1 is day 0.
     * @param array<int, int> $reached How many careers reached each level, keyed by level.
     * @param float $xpPerDay XP a day, over every day of every career.
     * @param float $lossRate Days lost as a fraction of days played, 0 to 1.
     * @param array<int, float> $drops The drops a career finds in each tier, on average, keyed by
     *     tier. A career ends at the top level, so the last tier counts only until then.
     * @param float $dropsPerDay Drops a day, over every day of every career.
     */
    public function __construct(
        public readonly PlayStyle $style,
        public readonly ?Background $background,
        public readonly int $careers,
        public readonly array $averageDay,
        public readonly array $reached,
        public readonly float $xpPerDay,
        public readonly float $lossRate,
        public readonly array $drops = [],
        public readonly float $dropsPerDay = 0.0,
    ) {
    }

    /**
     * @param non-empty-list<Career> $careers
     * @param int $tiers How many gear tiers there are.
     */
    public static function from(PlayStyle $style, ?Background $background, array $careers, int $maxLevel, int $tiers = 0): self
    {
        $days = 0;
        $xp = 0;
        $lost = 0;
        $totals = [];
        $counts = [];
        $drops = array_fill_keys($tiers > 0 ? range(1, $tiers) : [], 0.0);
        foreach ($careers as $career) {
            $days += $career->days;
            $xp += $career->xp;
            $lost += $career->daysLost;
            foreach ($career->reached as $level => $day) {
                $totals[$level] = ($totals[$level] ?? 0) + $day;
                $counts[$level] = ($counts[$level] ?? 0) + 1;
            }
            foreach ($career->drops as $tier => $found) {
                $drops[$tier] = ($drops[$tier] ?? 0.0) + $found;
            }
        }
        ksort($drops);

        $averageDay = [];
        $reached = [];
        for ($level = 1; $level <= $maxLevel; $level++) {
            $reached[$level] = $counts[$level] ?? 0;
            if ($reached[$level] > 0) {
                $averageDay[$level] = ($totals[$level] ?? 0) / $reached[$level];
            }
        }

        return new self(
            $style,
            $background,
            max(1, count($careers)),
            $averageDay,
            $reached,
            $days > 0 ? $xp / $days : 0.0,
            $days > 0 ? $lost / $days : 0.0,
            array_map(static fn (float $found): float => $found / count($careers), $drops),
            $days > 0 ? array_sum($drops) / $days : 0.0,
        );
    }

    /**
     * The drops a career finds in a tier, on average.
     */
    public function dropsIn(int $tier): float
    {
        return $this->drops[$tier] ?? 0.0;
    }

    /**
     * The average day a level was reached, or null when no career reached it.
     */
    public function day(int $level): ?float
    {
        return $this->averageDay[$level] ?? null;
    }

    /**
     * True when every career reached the level.
     */
    public function allReached(int $level): bool
    {
        return ($this->reached[$level] ?? 0) === $this->careers;
    }
}
