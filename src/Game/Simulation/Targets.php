<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Game\Patrol\PatrolRules;
use FreeCountry\Game\Patrol\Risk;

/**
 * The Phase 2 targets in docs/decisions.md, and the margins the tests hold them to.
 *
 * These are design goals, not game numbers: the game never reads them. bin/simulate checks each
 * run against them, and the tests check fixed-seed runs. The days-lost targets use one sitting with
 * no natural healing, the worst case.
 */
final class Targets
{
    /** Playing Quiet, about 1 day in 10 ends in a loss. Held between these, as fractions. */
    public const QUIET_DAYS_LOST = [0.07, 0.13];

    /** On Patrol, about 1 day in 5 ends in a loss. Held between these, as fractions. */
    public const PATROL_DAYS_LOST = [0.15, 0.25];

    /** Hunting a lot, about every other day ends in a loss. Held between these, as fractions. */
    public const HUNTER_DAYS_LOST = [0.40, 0.60];

    /** Fights average 3 to 5 rounds at every risk. */
    public const ROUNDS = [3.0, 5.0];

    /** A full heal costs about 2 Patrol wins. Held between these. */
    public const FULL_HEAL_IN_PATROL_WINS = [1.6, 2.4];

    /**
     * Quiet pays half and Hunt double what Patrol pays, for every enemy's XP and supplies, give or
     * take this much for rounding to whole numbers.
     */
    public const PAY_ROUNDING = 1;

    public static function rounds(RiskFights $risk): TargetCheck
    {
        return new TargetCheck(
            'Rounds a fight, ' . $risk->risk->label(),
            sprintf('%s to %s', self::number(self::ROUNDS[0], 0), self::number(self::ROUNDS[1], 0)),
            self::number($risk->rounds, 2),
            self::within($risk->rounds, self::ROUNDS),
        );
    }

    /**
     * Quiet pays half and Hunt double, for every enemy.
     *
     * @param list<EnemyFights> $enemies
     */
    public static function pay(PatrolRules $rules, array $enemies): TargetCheck
    {
        $holds = $enemies !== [];
        $totals = ['quiet' => 0, 'patrol' => 0, 'hunt' => 0];
        foreach ($enemies as $result) {
            foreach ([$result->stats->xp, $result->stats->supplies] as $amount) {
                $quiet = $rules->pay(Risk::Quiet, $amount);
                $patrol = $rules->pay(Risk::Patrol, $amount);
                $hunt = $rules->pay(Risk::Hunt, $amount);
                $holds = $holds
                    && abs(2 * $quiet - $patrol) <= self::PAY_ROUNDING
                    && abs($hunt - 2 * $patrol) <= self::PAY_ROUNDING;
                $totals['quiet'] += $quiet;
                $totals['patrol'] += $patrol;
                $totals['hunt'] += $hunt;
            }
        }

        $percent = static fn (int $total): string => $totals['patrol'] > 0
            ? self::number(100 * $total / $totals['patrol'], 0) . '%'
            : 'none';

        return new TargetCheck(
            'Pay against Patrol',
            'Quiet half, Hunt double',
            sprintf('Quiet %s, Hunt %s', $percent($totals['quiet']), $percent($totals['hunt'])),
            $holds,
        );
    }

    /**
     * @param int $price What the aid station charges to heal from empty to full.
     */
    public static function fullHeal(int $price, RiskFights $patrol): TargetCheck
    {
        $wins = $patrol->suppliesPerWin > 0 ? $price / $patrol->suppliesPerWin : INF;

        return new TargetCheck(
            'A full heal, in Patrol wins',
            sprintf('About 2 (%s to %s)', self::number(self::FULL_HEAL_IN_PATROL_WINS[0], 1), self::number(self::FULL_HEAL_IN_PATROL_WINS[1], 1)),
            sprintf('%s (%d supplies, %s a win)', is_finite($wins) ? self::number($wins, 2) : 'never', $price, self::number($patrol->suppliesPerWin, 1)),
            self::within($wins, self::FULL_HEAL_IN_PATROL_WINS),
        );
    }

    /**
     * The days-lost target for a play style, or null for two sittings: the targets use one.
     */
    public static function daysLost(DayResults $days): ?TargetCheck
    {
        if ($days->sittings !== Sittings::One) {
            return null;
        }

        [$range, $goal] = match ($days->style) {
            PlayStyle::Quiet => [self::QUIET_DAYS_LOST, 'About 1 in 10'],
            PlayStyle::Patrol => [self::PATROL_DAYS_LOST, 'About 1 in 5'],
            PlayStyle::Hunter => [self::HUNTER_DAYS_LOST, 'About 1 in 2'],
        };

        return new TargetCheck(
            'Days lost, ' . $days->style->label(),
            sprintf('%s (%s to %s)', $goal, self::percent($range[0]), self::percent($range[1])),
            self::percent($days->lossRate()),
            self::within($days->lossRate(), $range),
        );
    }

    /**
     * A fraction as a percentage with one decimal, like "18.6%".
     */
    public static function percent(float $fraction): string
    {
        return self::number(100 * $fraction, 1) . '%';
    }

    public static function number(float $value, int $decimals): string
    {
        return number_format($value, $decimals, '.', ',');
    }

    /**
     * @param array{float, float} $range
     */
    private static function within(float $value, array $range): bool
    {
        return $value >= $range[0] && $value <= $range[1];
    }
}
