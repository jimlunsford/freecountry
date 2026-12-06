<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

/**
 * One boss run in many careers of one play style: how often it opened and was won, how many days
 * it was tried, the days from its opening to its win, and the day it was won. The careful player
 * starts an open run at the start of each game day (decision 62).
 */
final class RunPace
{
    /** The percentile the slow side is reported at. */
    public const PERCENTILE = 90;

    /**
     * @param string $run The run's id.
     * @param int $careers Careers played.
     * @param int $opened Careers the run opened in.
     * @param int $won Careers it was won in.
     * @param float $tries Days it was tried, the win's day included, on average over the careers
     *     that won it.
     * @param float $triesSlow The same at the PERCENTILE.
     * @param float $days Days from its opening to its win, on average over the careers that won it.
     * @param float $daysSlow The same at the PERCENTILE.
     * @param float $day The day it was won, counted from day 1, on average over the careers that
     *     won it.
     */
    public function __construct(
        public readonly string $run,
        public readonly int $careers,
        public readonly int $opened,
        public readonly int $won,
        public readonly float $tries,
        public readonly float $triesSlow,
        public readonly float $days,
        public readonly float $daysSlow,
        public readonly float $day,
    ) {
    }

    /**
     * @param non-empty-list<StoryPace> $paces
     */
    public static function from(string $run, array $paces): self
    {
        $opened = 0;
        $tries = [];
        $days = [];
        $won = [];
        foreach ($paces as $pace) {
            if (isset($pace->runOpened[$run])) {
                $opened++;
            }
            $length = $pace->runDays($run);
            if ($length === null) {
                continue;
            }
            $tries[] = (float) ($pace->runTries[$run] ?? 0);
            $days[] = $length;
            $won[] = (float) StoryPace::day($pace->runWon[$run] ?? 0.0);
        }

        return new self(
            $run,
            count($paces),
            $opened,
            count($days),
            self::average($tries),
            self::percentile($tries),
            self::average($days),
            self::percentile($days),
            self::average($won),
        );
    }

    /**
     * True when the run was won in every career.
     */
    public function allWon(): bool
    {
        return $this->won === $this->careers;
    }

    /**
     * @param list<float> $values
     */
    private static function average(array $values): float
    {
        return $values === [] ? INF : array_sum($values) / count($values);
    }

    /**
     * The value at the PERCENTILE, by the nearest rank.
     *
     * @param list<float> $values
     */
    private static function percentile(array $values): float
    {
        if ($values === []) {
            return INF;
        }
        sort($values);
        $rank = max(1, (int) ceil(self::PERCENTILE / 100 * count($values)));

        return $values[$rank - 1];
    }
}
