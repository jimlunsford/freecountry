<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Account\Background;

/**
 * The career simulator's results for one play style: the average day each level is reached, the
 * drops a career finds in each tier, the shopping: how long after reaching a tier's level the
 * player wears its weapon and armor, and how long after a kit level its kit, the story pace and
 * the safehouse board.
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
     * @param array<int, float> $weaponLag Days from reaching a tier's level to wearing its weapon
     *     or better, on average, keyed by tier from 2. A career that ends first counts the days
     *     to its end.
     * @param array<int, float> $armorLag The same for armor.
     * @param array<int, float> $kitLag Days from reaching a kit level to wearing its kit or a
     *     newer one, keyed by level.
     * @param array<int, float> $weaponDay The average day a career first wears each tier's weapon
     *     or better, keyed by tier. A career that ends first counts the day after its last.
     * @param array<int, float> $armorDay The same for armor.
     * @param float $spent Supplies spent at Dutch's a career, on average.
     * @param float $sold Supplies Dutch paid a career, on average.
     * @param float $bought Items bought a career, on average.
     * @param float $dropsWorn Drops worn a career, on average.
     * @param float $dropsSold Drops sold a career, on average.
     * @param float $keptPerDay Supplies kept a day, before Dutch's: earned, less what heals,
     *     bandages, events and losses took.
     * @param float $kept Supplies kept a career, on average, the same way.
     * @param StoryResults|null $story The story pace, when the careers played the story.
     * @param BoardResults|null $board The safehouse board, when the careers played it.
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
        public readonly array $weaponLag = [],
        public readonly array $armorLag = [],
        public readonly array $kitLag = [],
        public readonly array $weaponDay = [],
        public readonly array $armorDay = [],
        public readonly float $spent = 0.0,
        public readonly float $sold = 0.0,
        public readonly float $bought = 0.0,
        public readonly float $dropsWorn = 0.0,
        public readonly float $dropsSold = 0.0,
        public readonly float $keptPerDay = 0.0,
        public readonly float $kept = 0.0,
        public readonly ?StoryResults $story = null,
        public readonly ?BoardResults $board = null,
    ) {
    }

    /**
     * @param non-empty-list<Career> $careers
     * @param array<int, int> $tierLevels The level each gear tier comes in at, keyed by tier.
     * @param list<int> $kitLevels The levels the best kit changes at.
     * @param array<int, int> $storyLevels Each story step's level, keyed by step from 1, when the
     *     careers played the story.
     * @param list<string> $runs The boss runs, by id, in order, when the careers played them.
     */
    public static function from(PlayStyle $style, ?Background $background, array $careers, int $maxLevel, array $tierLevels = [], array $kitLevels = [], array $storyLevels = [], array $runs = []): self
    {
        $days = 0;
        $xp = 0;
        $lost = 0;
        $kept = 0;
        $totals = [];
        $counts = [];
        $drops = array_fill_keys(array_keys($tierLevels), 0.0);
        $shop = ['spent' => 0, 'sold' => 0, 'bought' => 0, 'dropsWorn' => 0, 'dropsSold' => 0];
        foreach ($careers as $career) {
            $days += $career->days;
            $xp += $career->xp;
            $lost += $career->daysLost;
            $kept += $career->kept;
            foreach ($career->reached as $level => $day) {
                $totals[$level] = ($totals[$level] ?? 0) + $day;
                $counts[$level] = ($counts[$level] ?? 0) + 1;
            }
            foreach ($career->drops as $tier => $found) {
                $drops[$tier] = ($drops[$tier] ?? 0.0) + $found;
            }
            $shop['spent'] += $career->spent;
            $shop['sold'] += $career->sold;
            $shop['bought'] += $career->bought;
            $shop['dropsWorn'] += $career->dropsWorn;
            $shop['dropsSold'] += $career->dropsSold;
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

        $weaponLag = $armorLag = $weaponDay = $armorDay = [];
        foreach ($tierLevels as $tier => $level) {
            if ($tier < 2) {
                continue;
            }
            [$weaponLag[$tier], $weaponDay[$tier]] = self::lag($careers, $level, static fn (Career $career): ?int => $career->weaponDays[$tier] ?? null);
            [$armorLag[$tier], $armorDay[$tier]] = self::lag($careers, $level, static fn (Career $career): ?int => $career->armorDays[$tier] ?? null);
        }
        $kitLag = [];
        foreach ($kitLevels as $level) {
            [$kitLag[$level]] = self::lag($careers, $level, static fn (Career $career): ?int => $career->kitDays[$level] ?? null);
        }

        $count = count($careers);
        $paces = [];
        $boards = [];
        foreach ($careers as $career) {
            if ($career->story !== null) {
                $paces[] = $career->story;
            }
            if ($career->board !== null) {
                $boards[] = $career->board;
            }
        }

        return new self(
            $style,
            $background,
            max(1, $count),
            $averageDay,
            $reached,
            $days > 0 ? $xp / $days : 0.0,
            $days > 0 ? $lost / $days : 0.0,
            array_map(static fn (float $found): float => $found / $count, $drops),
            $days > 0 ? array_sum($drops) / $days : 0.0,
            $weaponLag,
            $armorLag,
            $kitLag,
            $weaponDay,
            $armorDay,
            $shop['spent'] / $count,
            $shop['sold'] / $count,
            $shop['bought'] / $count,
            $shop['dropsWorn'] / $count,
            $shop['dropsSold'] / $count,
            $days > 0 ? $kept / $days : 0.0,
            $kept / $count,
            $paces === [] || $storyLevels === [] ? null : StoryResults::from($paces, $storyLevels, $runs),
            $boards === [] ? null : BoardResults::from($boards),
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
     * The share of what a career keeps and sells that it spends at Dutch's, 0 when it keeps
     * nothing.
     */
    public function spentShare(): float
    {
        $had = $this->kept + $this->sold;

        return $had > 0 ? $this->spent / $had : 0.0;
    }

    /**
     * True when every career reached the level.
     */
    public function allReached(int $level): bool
    {
        return ($this->reached[$level] ?? 0) === $this->careers;
    }

    /**
     * Days from reaching a level to a career's first day in some gear, and the average of that
     * first day, over the careers that reached the level. A career that ended first counts the
     * day after its last. INF for both when no career reached the level.
     *
     * @param non-empty-list<Career> $careers
     * @param \Closure(Career): ?int $worn The day a career first wore the gear, or null.
     * @return array{float, float}
     */
    private static function lag(array $careers, int $level, \Closure $worn): array
    {
        $lags = 0;
        $days = 0;
        $count = 0;
        foreach ($careers as $career) {
            $reached = $career->reached[$level] ?? null;
            if ($reached === null) {
                continue;
            }
            $day = $worn($career) ?? $career->days + 1;
            $lags += max(0, $day - $reached);
            $days += $day;
            $count++;
        }

        return $count > 0 ? [$lags / $count, $days / $count] : [INF, INF];
    }
}
