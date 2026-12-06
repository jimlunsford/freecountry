<?php

declare(strict_types=1);

namespace FreeCountry\Game\Board;

use FreeCountry\Clock\GameClock;

/**
 * Picks the board for a game day from the jobs in config/story.php, with nothing stored, the way
 * DailyLine picks the town's lines: the same board for everyone, new at 0400.
 *
 * The days go in runs: with 12 jobs and three on a board, a run is four days, and each job is on the
 * board once in it. A run's order is a shuffle that comes only from the run's number, and its first
 * board shares no job with the run before's last one, so no job is up two days running.
 */
final class BoardPick
{
    private const SEED = 'board';

    /**
     * The board for a game day, like "2026-12-05": $size different jobs, in the board's order.
     *
     * @param list<string> $jobs Every job id. At least three boards' worth.
     * @return list<string>
     */
    public static function jobs(array $jobs, int $size, string $gameDay): array
    {
        $days = self::days(count($jobs), $size);
        $number = GameClock::dayNumber($gameDay);
        $order = self::order(count($jobs), $size, intdiv($number, $days));
        $place = $number % $days;

        return array_map(static fn (int $job): string => $jobs[$job], array_slice($order, $place * $size, $size));
    }

    /**
     * Days in a run: one board for each $size jobs.
     */
    public static function days(int $count, int $size): int
    {
        if ($size < 1 || $count < 3 * $size) {
            throw new \InvalidArgumentException(sprintf('A board of %d needs at least %d jobs: three boards, so a run can start away from the run before. There are %d.', $size, 3 * $size, $count));
        }

        return intdiv($count, $size);
    }

    /**
     * One run's order: a shuffle of the jobs' places whose first board shares no job with the last
     * board of the run before. A job that would be on both swaps with the first one in the run's
     * middle boards that isn't. The swap never touches a run's last board, so the run before ends on
     * the last board of its own shuffle.
     *
     * @return list<int>
     */
    private static function order(int $count, int $size, int $run): array
    {
        $days = self::days($count, $size);
        $order = self::shuffle($count, $run);
        $before = array_slice(self::shuffle($count, $run - 1), ($days - 1) * $size, $size);
        $next = $size;
        for ($place = 0; $place < $size; $place++) {
            if (!in_array($order[$place], $before, true)) {
                continue;
            }
            while (in_array($order[$next], $before, true)) {
                $next++;
            }
            [$order[$place], $order[$next]] = [$order[$next], $order[$place]];
            $next++;
        }

        return array_values($order);
    }

    /**
     * Shuffles the places 0 to $count - 1 by SHA-256 keys made from the seed, the run and the place,
     * so the shuffle is the same on every server and every PHP version.
     *
     * @return list<int>
     */
    private static function shuffle(int $count, int $run): array
    {
        $key = static fn (int $place): string => hash('sha256', self::SEED . ':' . $run . ':' . $place);
        $order = range(0, $count - 1);
        usort($order, static fn (int $a, int $b): int => strcmp($key($a), $key($b)));

        return $order;
    }
}
