<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Game\Faction;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\Patrol\PatrolRules;
use FreeCountry\Game\Patrol\Risk;
use FreeCountry\Game\Shop\ShopRules;

/**
 * The targets in docs/decisions.md, and the margins the tests hold them to: Phase 2's at level 1,
 * and Phase 3's at every level, for the career pace, Dutch's prices and the backgrounds.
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

    /**
     * The same targets at every level from 2 to 10, wearing Dutch's weapon, armor and the best kit
     * for the level. The hard side is Phase 2's. The easy side is wider, because the player pulls
     * a little ahead as levels climb.
     */
    public const LEVEL_QUIET_DAYS_LOST = [0.04, 0.13];

    public const LEVEL_PATROL_DAYS_LOST = [0.13, 0.25];

    public const LEVEL_HUNTER_DAYS_LOST = [0.36, 0.60];

    /**
     * No level runs harder than level 1: at every level above it, days lost at each risk are at
     * most level 1's plus this, as a fraction. It is the room left for sampling noise: 2 points.
     */
    public const LEVEL_ONE_MARGIN = 0.02;

    /** Fights average 3 to 5 rounds at every risk and every level. */
    public const ROUNDS = [3.0, 5.0];

    /** A full heal costs about 2 Patrol wins, at every level. Held between these. */
    public const FULL_HEAL_IN_PATROL_WINS = [1.6, 2.4];

    /**
     * Hunt pays double Patrol's supplies and XP, for every enemy, give or take this much for
     * rounding to whole numbers. Quiet's XP has its own target, and its supplies are set by the
     * price pace: enough to buy each tier on Quiet's schedule.
     */
    public const PAY_ROUNDING = 1;

    /** A careful Patrol player reaches level 2 on day one: the average day, at most. */
    public const PATROL_LEVEL_2_DAY = 1.3;

    /** And level 4 by the end of the first week: the average day, at most. */
    public const PATROL_LEVEL_4_DAY = 7.0;

    /** And level 10 around day 25: the average day, between these. */
    public const PATROL_LEVEL_10_DAY = [22.0, 28.0];

    /** A hunter reaches level 10 in about half the Patrol time: a share of it, between these. */
    public const HUNTER_LEVEL_10_SHARE = [0.4, 0.6];

    /** A day on Quiet earns about half a Patrol day's XP: a share of it, between these. */
    public const QUIET_XP_SHARE = [0.45, 0.55];

    /** Level 10 on Quiet takes about 2 months: the average day, between these. */
    public const QUIET_LEVEL_10_DAY = [45.0, 75.0];

    /**
     * Drops are rare. On Patrol about one a tier: a career's drops in each tier it plays through,
     * on average, between these.
     */
    public const PATROL_DROPS_PER_TIER = [0.7, 1.4];

    /** And one every five days or so: drops a day on Patrol, between these. */
    public const PATROL_DROPS_PER_DAY = [0.15, 0.25];

    /** About three a tier for the hunter, between these. */
    public const HUNTER_DROPS_PER_TIER = [2.2, 4.0];

    /** Almost none on Quiet: drops a tier, at most this many. */
    public const QUIET_DROPS_PER_TIER = 0.5;

    /**
     * Dutch's prices let a careful player wear each new tier's weapon and armor around the day they
     * reach its level, on every risk: at most this many days after it, on average, in careers where
     * they buy all their gear from Dutch.
     */
    public const TIER_GEAR_DAYS = 2.0;

    /** And the best kit for each level within a few days of it: at most this many. */
    public const KIT_DAYS = 3.0;

    /**
     * Prices matter: Dutch's gear takes at least this share of what a careful player keeps and
     * sells over a career, on every risk.
     */
    public const SPENT_SHARE = 0.5;

    /**
     * The captured piece is a real saving goal, not an every-tier buy: at every tier from 2, it
     * costs at least this many days of what a careful Patrol player keeps.
     */
    public const CAPTURED_PATROL_DAYS = 3.0;

    /**
     * No background is the obvious pick. Between the background with the fewest days lost and
     * the one with the most, at most this many, as fractions, by play style.
     */
    public const BACKGROUND_DAYS_LOST_SPREAD = ['quiet' => 0.03, 'patrol' => 0.04, 'hunter' => 0.07];

    /** The most XP a day is at most this much more than the least, as a fraction. */
    public const BACKGROUND_XP_SPREAD = 0.08;

    /**
     * The most supplies kept a day is at most this much more than the least, as a fraction, on
     * Patrol and for the hunter. A Quiet day keeps too few for a share of it to mean much.
     */
    public const BACKGROUND_SUPPLIES_SPREAD = 0.25;

    /**
     * The story pace (decision 54): the share of careers that find each set from the second on before
     * the level its step waits on, at the worst step, for a careful Quiet or Patrol player.
     */
    public const STORY_SETS_IN_TIME = 0.95;

    /**
     * The safehouse board (decision 52): each job, on the days it is up, is done on at least this
     * share of them, on every risk.
     */
    public const BOARD_JOB_DONE = 0.85;

    /**
     * The whole board is done on about this share of days or more, on every risk, so a second wind
     * comes about once a week (decision 53).
     */
    public const FULL_BOARD = 0.70;

    /** The jobs pay a small sum: at most this share of what a day earns besides, on every risk. */
    public const BOARD_PAY_SHARE = 0.10;

    /**
     * The jobs a careful player can't finish on BOARD_JOB_DONE of their days at any count their
     * lines allow, by play style. Events' lines count patrols in the plural, so it asks for 2, and a
     * hunter is out for the day after a loss on about 2 days in 5, with few scouts and riflemen in
     * Hunt's fights. docs/decisions.md (Phase 4, prompt 2) has the numbers and what would change them.
     */
    public const BOARD_OUT_OF_REACH = [
        'quiet' => ['events'],
        'patrol' => ['events'],
        'hunter' => ['riflemen', 'scouts', 'russia-wins', 'corredor-wins', 'events'],
    ];

    /** The play styles whose full board can't reach FULL_BOARD, for the jobs above. */
    public const FULL_BOARD_OUT_OF_REACH = ['hunter'];

    /**
     * The jobs out of reach for a play style, from BOARD_OUT_OF_REACH.
     *
     * @return list<string>
     */
    public static function boardOutOfReach(PlayStyle $style): array
    {
        return self::BOARD_OUT_OF_REACH[$style->value];
    }

    /**
     * True when a play style's full board is out of reach, from FULL_BOARD_OUT_OF_REACH.
     */
    public static function fullBoardOutOfReach(PlayStyle $style): bool
    {
        return in_array($style->value, self::FULL_BOARD_OUT_OF_REACH, true);
    }

    public static function rounds(RiskFights $risk, int $level = 1): TargetCheck
    {
        return new TargetCheck(
            'Rounds a fight, ' . $risk->risk->label() . self::atLevel($level),
            sprintf('%s to %s', self::number(self::ROUNDS[0], 0), self::number(self::ROUNDS[1], 0)),
            self::number($risk->rounds, 2),
            self::within($risk->rounds, self::ROUNDS),
        );
    }

    /**
     * Hunt pays double Patrol's supplies and XP, for every enemy. Quiet's supplies are shown: the
     * price pace sets them.
     *
     * @param list<EnemyFights> $enemies
     */
    public static function pay(PatrolRules $rules, array $enemies): TargetCheck
    {
        $holds = $enemies !== [];
        $totals = ['quiet' => 0, 'patrol' => 0, 'hunt' => 0];
        foreach ($enemies as $result) {
            $supplies = $result->stats->supplies;
            $quiet = $rules->pay(Risk::Quiet, $supplies);
            $patrol = $rules->pay(Risk::Patrol, $supplies);
            $hunt = $rules->pay(Risk::Hunt, $supplies);
            $holds = $holds
                && abs($hunt - 2 * $patrol) <= self::PAY_ROUNDING
                && abs($rules->xp(Risk::Hunt, $result->stats->xp) - 2 * $rules->xp(Risk::Patrol, $result->stats->xp)) <= self::PAY_ROUNDING;
            $totals['quiet'] += $quiet;
            $totals['patrol'] += $patrol;
            $totals['hunt'] += $hunt;
        }

        $percent = static fn (int $total): string => $totals['patrol'] > 0
            ? self::number(100 * $total / $totals['patrol'], 0) . '%'
            : 'none';

        return new TargetCheck(
            'Supplies against Patrol',
            'Hunt double, Quiet set by the price pace',
            sprintf('Quiet %s, Hunt %s', $percent($totals['quiet']), $percent($totals['hunt'])),
            $holds,
        );
    }

    /**
     * @param int $price What the aid station charges to heal from empty to full.
     */
    public static function fullHeal(int $price, RiskFights $patrol, int $level = 1): TargetCheck
    {
        $wins = $patrol->suppliesPerWin > 0 ? $price / $patrol->suppliesPerWin : INF;

        return new TargetCheck(
            'A full heal, in Patrol wins' . self::atLevel($level),
            sprintf('About 2 (%s to %s)', self::number(self::FULL_HEAL_IN_PATROL_WINS[0], 1), self::number(self::FULL_HEAL_IN_PATROL_WINS[1], 1)),
            sprintf('%s (%d supplies, %s a win)', is_finite($wins) ? self::number($wins, 2) : 'never', $price, self::number($patrol->suppliesPerWin, 1)),
            self::within($wins, self::FULL_HEAL_IN_PATROL_WINS),
        );
    }

    /**
     * The days-lost target for a play style, or null for two sittings: the targets use one. At
     * level 1 it is Phase 2's target. Above it, the wider margin for every level.
     */
    public static function daysLost(DayResults $days): ?TargetCheck
    {
        if ($days->sittings !== Sittings::One) {
            return null;
        }

        $range = self::daysLostRange($days->style, $days->level);
        $goal = match ($days->style) {
            PlayStyle::Quiet => 'About 1 in 10',
            PlayStyle::Patrol => 'About 1 in 5',
            PlayStyle::Hunter => 'About 1 in 2',
        };

        return new TargetCheck(
            'Days lost, ' . $days->style->label() . self::atLevel($days->level),
            sprintf('%s (%s to %s)', $goal, self::percent($range[0]), self::percent($range[1])),
            self::percent($days->lossRate()),
            self::within($days->lossRate(), $range),
        );
    }

    /**
     * @return array{float, float}
     */
    public static function daysLostRange(PlayStyle $style, int $level): array
    {
        if ($level === 1) {
            return match ($style) {
                PlayStyle::Quiet => self::QUIET_DAYS_LOST,
                PlayStyle::Patrol => self::PATROL_DAYS_LOST,
                PlayStyle::Hunter => self::HUNTER_DAYS_LOST,
            };
        }

        return match ($style) {
            PlayStyle::Quiet => self::LEVEL_QUIET_DAYS_LOST,
            PlayStyle::Patrol => self::LEVEL_PATROL_DAYS_LOST,
            PlayStyle::Hunter => self::LEVEL_HUNTER_DAYS_LOST,
        };
    }

    /**
     * No level runs harder than level 1, for one play style: at every level above 1, days lost are
     * at most level 1's plus LEVEL_ONE_MARGIN.
     *
     * @param array<int, DayResults> $byLevel One sitting, keyed by level, level 1 included.
     */
    public static function noHarderThanLevelOne(PlayStyle $style, array $byLevel): TargetCheck
    {
        $first = isset($byLevel[1]) ? $byLevel[1]->lossRate() : null;
        $above = array_filter($byLevel, static fn (int $level): bool => $level > 1, ARRAY_FILTER_USE_KEY);
        $rates = array_map(static fn (DayResults $result): float => $result->lossRate(), $above);
        $over = $first === null ? [] : array_keys(array_filter($rates, static fn (float $rate): bool => $rate > $first + self::LEVEL_ONE_MARGIN));
        $high = $rates === [] ? 0.0 : max($rates);

        return new TargetCheck(
            'No level harder than level 1, ' . $style->label(),
            $first === null
                ? 'Level 1 plus ' . self::number(100 * self::LEVEL_ONE_MARGIN, 0) . ' points'
                : sprintf('At most %s (level 1 plus %s points)', self::percent($first + self::LEVEL_ONE_MARGIN), self::number(100 * self::LEVEL_ONE_MARGIN, 0)),
            $rates === []
                ? 'none'
                : sprintf(
                    'Highest %s (level %d)%s',
                    self::percent($high),
                    (int) array_search($high, $rates, true),
                    $over === [] ? '' : ', over at level ' . implode(', ', $over),
                ),
            $first !== null && $rates !== [] && $over === [],
        );
    }

    /**
     * The career pace: Patrol's day for levels 2, 4 and 10, the hunter's share of Patrol's time to
     * level 10, Quiet's share of Patrol's XP a day, and Quiet's day for level 10.
     *
     * @param array<string, CareerResults> $careers Keyed by play style.
     * @return list<TargetCheck>
     */
    public static function career(array $careers): array
    {
        $quiet = $careers[PlayStyle::Quiet->value] ?? null;
        $patrol = $careers[PlayStyle::Patrol->value] ?? null;
        $hunter = $careers[PlayStyle::Hunter->value] ?? null;
        if ($quiet === null || $patrol === null || $hunter === null) {
            throw new \InvalidArgumentException('The career targets need a Quiet, a Patrol and a hunter career.');
        }

        $day = static fn (CareerResults $results, int $level): float => $results->allReached($level) ? ($results->day($level) ?? INF) : INF;
        $patrolTen = $day($patrol, 10);
        $hunterShare = is_finite($patrolTen) && $patrolTen > 0 ? $day($hunter, 10) / $patrolTen : INF;
        $xpShare = $patrol->xpPerDay > 0 ? $quiet->xpPerDay / $patrol->xpPerDay : INF;
        $days = static fn (float $value): string => is_finite($value) ? 'day ' . self::number($value, 1) : 'not reached by all';

        return [
            new TargetCheck('Patrol player, level 2', 'Day 1 (at most ' . self::number(self::PATROL_LEVEL_2_DAY, 1) . ')', $days($day($patrol, 2)), $day($patrol, 2) <= self::PATROL_LEVEL_2_DAY),
            new TargetCheck('Patrol player, level 4', 'By day 7', $days($day($patrol, 4)), $day($patrol, 4) <= self::PATROL_LEVEL_4_DAY),
            new TargetCheck(
                'Patrol player, level 10',
                sprintf('Around day 25 (%s to %s)', self::number(self::PATROL_LEVEL_10_DAY[0], 0), self::number(self::PATROL_LEVEL_10_DAY[1], 0)),
                $days($patrolTen),
                self::within($patrolTen, self::PATROL_LEVEL_10_DAY),
            ),
            new TargetCheck(
                'Hunter, level 10, against Patrol',
                sprintf('About half the time (%s to %s)', self::percent(self::HUNTER_LEVEL_10_SHARE[0]), self::percent(self::HUNTER_LEVEL_10_SHARE[1])),
                is_finite($hunterShare) ? self::percent($hunterShare) : 'not reached by all',
                self::within($hunterShare, self::HUNTER_LEVEL_10_SHARE),
            ),
            new TargetCheck(
                'Quiet player, XP a day against Patrol',
                sprintf('About half (%s to %s)', self::percent(self::QUIET_XP_SHARE[0]), self::percent(self::QUIET_XP_SHARE[1])),
                is_finite($xpShare) ? self::percent($xpShare) : 'none',
                self::within($xpShare, self::QUIET_XP_SHARE),
            ),
            new TargetCheck(
                'Quiet player, level 10',
                sprintf('About 2 months (day %s to %s)', self::number(self::QUIET_LEVEL_10_DAY[0], 0), self::number(self::QUIET_LEVEL_10_DAY[1], 0)),
                $days($day($quiet, 10)),
                self::within($day($quiet, 10), self::QUIET_LEVEL_10_DAY),
            ),
        ];
    }

    /**
     * The drop pace: on Patrol about one drop a tier and one every five days or so, about three a
     * tier for the hunter, and almost none on Quiet. A tier's count is a career's drops in it, on
     * average, over every tier but the last: a career ends partway through it, at the top level.
     *
     * @param array<string, CareerResults> $careers Keyed by play style.
     * @param int $tiers How many gear tiers there are.
     * @return list<TargetCheck>
     */
    public static function drops(array $careers, int $tiers): array
    {
        $quiet = $careers[PlayStyle::Quiet->value] ?? null;
        $patrol = $careers[PlayStyle::Patrol->value] ?? null;
        $hunter = $careers[PlayStyle::Hunter->value] ?? null;
        if ($quiet === null || $patrol === null || $hunter === null) {
            throw new \InvalidArgumentException('The drop targets need a Quiet, a Patrol and a hunter career.');
        }

        return [
            new TargetCheck(
                'Drops a tier, Patrol player',
                sprintf('About 1 (%s to %s)', self::number(self::PATROL_DROPS_PER_TIER[0], 1), self::number(self::PATROL_DROPS_PER_TIER[1], 1)),
                self::number(self::dropsPerTier($patrol, $tiers), 2),
                self::within(self::dropsPerTier($patrol, $tiers), self::PATROL_DROPS_PER_TIER),
            ),
            new TargetCheck(
                'Drops a day, Patrol player',
                sprintf('One every 5 days or so (%s to %s)', self::number(self::PATROL_DROPS_PER_DAY[0], 2), self::number(self::PATROL_DROPS_PER_DAY[1], 2)),
                sprintf('%s (one every %s days)', self::number($patrol->dropsPerDay, 3), $patrol->dropsPerDay > 0 ? self::number(1 / $patrol->dropsPerDay, 1) : 'no'),
                self::within($patrol->dropsPerDay, self::PATROL_DROPS_PER_DAY),
            ),
            new TargetCheck(
                'Drops a tier, Hunter',
                sprintf('About 3 (%s to %s)', self::number(self::HUNTER_DROPS_PER_TIER[0], 1), self::number(self::HUNTER_DROPS_PER_TIER[1], 1)),
                self::number(self::dropsPerTier($hunter, $tiers), 2),
                self::within(self::dropsPerTier($hunter, $tiers), self::HUNTER_DROPS_PER_TIER),
            ),
            new TargetCheck(
                'Drops a tier, Quiet player',
                sprintf('Almost none (at most %s)', self::number(self::QUIET_DROPS_PER_TIER, 1)),
                self::number(self::dropsPerTier($quiet, $tiers), 2),
                self::dropsPerTier($quiet, $tiers) <= self::QUIET_DROPS_PER_TIER,
            ),
        ];
    }

    /**
     * Dutch's prices, from careers where the player buys all their gear from Dutch: for each play
     * style, how soon after each tier's level they wear its weapon and armor, how soon after each
     * kit level its kit, and the share of their supplies the gear takes. Then the captured piece
     * in days of a careful Patrol player's savings, at every tier from 2.
     *
     * @param array<string, CareerResults> $careers Keyed by play style, with no drops.
     * @return list<TargetCheck>
     */
    public static function prices(array $careers, ShopRules $shop, Armory $armory): array
    {
        $checks = [];
        foreach (PlayStyle::cases() as $style) {
            $results = $careers[$style->value] ?? throw new \InvalidArgumentException('The price targets need a career for every play style.');
            $lags = [];
            foreach ($results->weaponLag as $tier => $lag) {
                $lags[sprintf('tier %d weapon', $tier)] = $lag;
            }
            foreach ($results->armorLag as $tier => $lag) {
                $lags[sprintf('tier %d armor', $tier)] = $lag;
            }
            $kit = [];
            foreach ($results->kitLag as $level => $lag) {
                $kit[sprintf('level %d', $level)] = $lag;
            }
            $checks[] = self::slowest("Dutch's weapon and armor, " . $style->label(), 'Around the level\'s day (at most ' . self::number(self::TIER_GEAR_DAYS, 0) . ' days after)', $lags, self::TIER_GEAR_DAYS);
            $checks[] = self::slowest('Best kit, ' . $style->label(), 'Within a few days of its level (at most ' . self::number(self::KIT_DAYS, 0) . ')', $kit, self::KIT_DAYS);
            $checks[] = new TargetCheck(
                "Spent at Dutch's, " . $style->label(),
                'At least ' . self::percent(self::SPENT_SHARE) . ' of what they keep and sell',
                self::percent($results->spentShare()),
                $results->spentShare() >= self::SPENT_SHARE,
            );
        }

        // The loop above checked that every play style has a career.
        $patrol = $careers[PlayStyle::Patrol->value];
        $days = [];
        for ($tier = 2; $tier <= $armory->rules()->tiers(); $tier++) {
            $price = min(
                $shop->buyPrice($armory->drop(Faction::Russia, Slot::Weapon, $tier), 0),
                $shop->buyPrice($armory->drop(Faction::Russia, Slot::Armor, $tier), 0),
            );
            $days[$tier] = $patrol->keptPerDay > 0 ? $price / $patrol->keptPerDay : INF;
        }
        $fewest = $days === [] ? 0.0 : min($days);
        $checks[] = new TargetCheck(
            'The captured piece, in days of Patrol savings',
            'A real saving goal (at least ' . self::number(self::CAPTURED_PATROL_DAYS, 0) . ' days at every tier from 2)',
            $days === [] ? 'none' : sprintf('%s to %s days', self::number($fewest, 1), self::number(max($days), 1)),
            $days !== [] && $fewest >= self::CAPTURED_PATROL_DAYS,
        );

        return $checks;
    }

    /**
     * The story pace (decision 54): a careful Quiet or Patrol player finds each set of story events,
     * from the second on, before the level its step waits on, in nearly every career. Not the first
     * set, and not the hunter: a player reaches level 2 on their first day, with few events behind
     * them, and the hunter's patrols run into few events. The story pace table shows how long they
     * wait.
     *
     * @param array<string, CareerResults> $careers Keyed by play style, played with the story.
     * @return list<TargetCheck>
     */
    public static function story(array $careers): array
    {
        $checks = [];
        foreach ([PlayStyle::Quiet, PlayStyle::Patrol] as $style) {
            $results = $careers[$style->value] ?? throw new \InvalidArgumentException('The story targets need a Quiet and a Patrol career.');
            $story = $results->story ?? throw new \InvalidArgumentException('The story targets need careers that played the story.');
            $worst = 1.0;
            foreach (array_keys($story->levels) as $step) {
                if ($step >= 2) {
                    $worst = min($worst, 1.0 - ($story->waitShare[$step] ?? 1.0));
                }
            }
            $checks[] = new TargetCheck(
                'Story sets in time, ' . $style->label(),
                sprintf('Each set from the second found before its level, nearly every career (at least %s)', self::percent(self::STORY_SETS_IN_TIME)),
                self::percent($worst) . ' at the worst step',
                $worst >= self::STORY_SETS_IN_TIME,
            );
        }

        return $checks;
    }

    /**
     * The safehouse board (decisions 52 and 53), on every risk: each job is done on most of the days
     * it is up, the whole board on about 70% of days or more, so a second wind comes about once a
     * week, and the jobs pay a small sum against a day's supplies. A job or a full board in
     * BOARD_OUT_OF_REACH or FULL_BOARD_OUT_OF_REACH is checked on its own, as out of reach.
     *
     * @param array<string, CareerResults> $careers Keyed by play style, played with the board.
     * @param int $windEvery Every this many full boards give a second wind.
     * @return list<TargetCheck>
     */
    public static function board(array $careers, int $windEvery): array
    {
        $checks = [];
        foreach (PlayStyle::cases() as $style) {
            $results = $careers[$style->value] ?? throw new \InvalidArgumentException('The board targets need a career for every play style.');
            $board = $results->board ?? throw new \InvalidArgumentException('The board targets need careers that played the board.');
            $short = array_flip(self::boardOutOfReach($style));
            $goal = sprintf('Each job done on at least %s of the days it is up', self::percent(self::BOARD_JOB_DONE));
            $inReach = array_diff_key($board->finishRate, $short);
            $lowest = $inReach === [] ? null : (string) array_search(min($inReach), $inReach, true);
            $checks[] = new TargetCheck(
                'Board jobs, ' . $style->label(),
                $goal . ($short === [] ? '' : ', but ' . implode(', ', array_keys($short))),
                $lowest === null ? 'none' : sprintf('%s at the lowest (%s)', self::percent($inReach[$lowest]), $lowest),
                $lowest !== null && $inReach[$lowest] >= self::BOARD_JOB_DONE,
            );
            $outOfReach = array_intersect_key($board->finishRate, $short);
            if ($short !== []) {
                $checks[] = new TargetCheck(
                    'Board jobs out of reach, ' . $style->label(),
                    $goal . ', at any count their lines allow',
                    implode(', ', array_map(static fn (string $job, float $rate): string => sprintf('%s %s', $job, self::percent($rate)), array_keys($outOfReach), $outOfReach)),
                    $outOfReach !== [] && min($outOfReach) >= self::BOARD_JOB_DONE,
                    true,
                );
            }
            $checks[] = new TargetCheck(
                'Full board, ' . $style->label(),
                sprintf('About %s of days or more, so a second wind about once a week', self::percent(self::FULL_BOARD)),
                sprintf('%s, a second wind every %s days', self::percent($board->fullRate), self::number($board->daysBetweenWinds($windEvery), 1)),
                $board->fullRate >= self::FULL_BOARD,
                self::fullBoardOutOfReach($style),
            );
            $checks[] = new TargetCheck(
                'Board pay, ' . $style->label(),
                sprintf('Small: at most %s of what a day earns besides', self::percent(self::BOARD_PAY_SHARE)),
                sprintf('%s a day, %s', self::number($board->payPerDay, 1), self::percent($board->payShare())),
                $board->payShare() <= self::BOARD_PAY_SHARE,
            );
        }

        return $checks;
    }

    /**
     * A career's drops a tier, on average over every tier but the last.
     */
    public static function dropsPerTier(CareerResults $results, int $tiers): float
    {
        $full = max(1, $tiers - 1);
        $total = 0.0;
        for ($tier = 1; $tier <= $full; $tier++) {
            $total += $results->dropsIn($tier);
        }

        return $total / $full;
    }

    /**
     * No background is the obvious pick: for one play style, the spread of days lost, XP a day and
     * supplies kept a day across the backgrounds.
     *
     * @param non-empty-list<DayResults> $results One per background, each over the same levels and
     *     days. Pass the backgrounds' totals, each added up over the levels played.
     * @return list<TargetCheck>
     */
    public static function backgrounds(PlayStyle $style, array $results): array
    {
        $lost = array_map(static fn (DayResults $result): float => $result->lossRate(), $results);
        $xp = array_map(static fn (DayResults $result): float => $result->perDay($result->xp), $results);
        $kept = array_map(static fn (DayResults $result): float => $result->keptPerDay(), $results);

        $lostSpread = max($lost) - min($lost);
        $lostLimit = self::BACKGROUND_DAYS_LOST_SPREAD[$style->value];
        $xpSpread = min($xp) > 0 ? max($xp) / min($xp) - 1 : INF;
        $checks = [
            new TargetCheck(
                'Backgrounds, days lost, ' . $style->label(),
                'Fewest to most, at most ' . self::points($lostLimit),
                self::points($lostSpread),
                $lostSpread <= $lostLimit,
            ),
            new TargetCheck(
                'Backgrounds, XP a day, ' . $style->label(),
                'Most at most ' . self::percent(self::BACKGROUND_XP_SPREAD) . ' over least',
                is_finite($xpSpread) ? self::percent($xpSpread) : 'none',
                $xpSpread <= self::BACKGROUND_XP_SPREAD,
            ),
        ];
        if ($style !== PlayStyle::Quiet) {
            $keptSpread = min($kept) > 0 ? max($kept) / min($kept) - 1 : INF;
            $checks[] = new TargetCheck(
                'Backgrounds, supplies kept a day, ' . $style->label(),
                'Most at most ' . self::percent(self::BACKGROUND_SUPPLIES_SPREAD) . ' over least',
                is_finite($keptSpread) ? self::percent($keptSpread) : 'none',
                $keptSpread <= self::BACKGROUND_SUPPLIES_SPREAD,
            );
        }

        return $checks;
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
     * The slowest of some waits in days, held to at most $limit.
     *
     * @param array<string, float> $lags Days, keyed by what was waited for.
     */
    private static function slowest(string $target, string $goal, array $lags, float $limit): TargetCheck
    {
        if ($lags === []) {
            return new TargetCheck($target, $goal, 'none', false);
        }
        $most = max($lags);
        $what = (string) array_search($most, $lags, true);

        return new TargetCheck(
            $target,
            $goal,
            is_finite($most) ? sprintf('%s days at most (%s)', self::number($most, 1), $what) : 'never, ' . $what,
            $most <= $limit,
        );
    }

    /**
     * A difference between two fractions in percentage points, like "2.4 points".
     */
    private static function points(float $fraction): string
    {
        return self::number(100 * $fraction, 1) . ' points';
    }

    private static function atLevel(int $level): string
    {
        return $level === 1 ? '' : ', level ' . $level;
    }

    /**
     * @param array{float, float} $range
     */
    private static function within(float $value, array $range): bool
    {
        return $value >= $range[0] && $value <= $range[1];
    }
}
