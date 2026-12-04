<?php

declare(strict_types=1);

namespace FreeCountry\Game;

use FreeCountry\Clock\GameClock;

/**
 * Picks the line for a game day from a list, with nothing stored.
 *
 * The lines play in a shuffled order and none repeats until all have played. Then the list is
 * shuffled again, and the new order never starts with the line that just played. The order
 * comes only from the game day and a seed, so every player sees the same line on the same day,
 * and it changes at 0400 when the game day does.
 *
 * Days are counted in runs as long as the list: with 30 lines, each run of 30 days plays each
 * line once.
 */
final class DailyLine
{
    /**
     * @param non-empty-list<string> $lines
     * @param string $seed Gives each list its own order, like "starikov" or "harlan".
     */
    public static function pick(array $lines, string $day, string $seed): string
    {
        $count = count($lines);
        $number = GameClock::dayNumber($day);
        $run = intdiv($number, $count);

        return $lines[self::order($count, $run, $seed)[$number % $count]];
    }

    /**
     * The order of one run: a shuffle of 0 to $count - 1 that never starts with the last line
     * of the run before.
     *
     * @return non-empty-list<int>
     */
    public static function order(int $count, int $run, string $seed): array
    {
        if ($count === 2) {
            // Two lines can only take turns.
            return [0, 1];
        }

        $order = self::shuffle($count, $run, $seed);
        if ($count > 2) {
            // The swap below never moves the last place, so the run before ends on the last
            // place of its own shuffle.
            $before = self::shuffle($count, $run - 1, $seed);
            if ($order[0] === $before[$count - 1]) {
                [$order[0], $order[1]] = [$order[1], $order[0]];
            }
        }

        return $order;
    }

    /**
     * Shuffles the places 0 to count - 1. Each place gets a SHA-256 key made from the seed, the
     * run and the place, and the places go in key order, so the shuffle is the same on every
     * server and every PHP version.
     *
     * @return non-empty-list<int>
     */
    private static function shuffle(int $count, int $run, string $seed): array
    {
        $key = static fn (int $place): string => hash('sha256', $seed . ':' . $run . ':' . $place);
        $order = range(0, max(0, $count - 1));
        usort($order, static fn (int $a, int $b): int => strcmp($key($a), $key($b)));

        return $order;
    }
}
