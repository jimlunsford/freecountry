<?php

declare(strict_types=1);

namespace FreeCountry\Game\Board;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Story\StoryBook;
use FreeCountry\Support\SettingsException;

/**
 * The safehouse board's rules: config/story.php's jobs with the numbers from config/balance.php.
 *
 * - Three jobs go up at 0400 each game day, the same for everyone (BoardPick, decision 52). Each
 *   asks for its count, counted for that game day, and pays its pay once, into carried supplies, when
 *   it finishes. No XP.
 * - A day the player finishes every job on the board is a full-board day. Every tenth one gives a
 *   second wind, unless the player already holds the most they can (decisions 53 and 61).
 * - A second wind, used while out until 0400 after a loss, puts the player back on their feet at
 *   half of full health and lifts the lock. One a day.
 *
 * Everything here follows from the game day and the player's board, so the game and the simulators
 * work it out the same way.
 */
final class BoardRules
{
    /** The most a job may ask for, and the most it may pay. */
    private const MAX_COUNT = 1000;

    private const MAX_PAY = 100000;

    /**
     * @param array<string, Job> $jobs Every job, by id, in config/story.php's order.
     * @param array<string, array{count: int, pay: int}> $numbers Each job's count and pay, by id.
     */
    public function __construct(
        private readonly array $jobs,
        private readonly array $numbers,
        public readonly int $boardSize,
        public readonly int $windHealthPercent,
        public readonly int $windsHeld,
        public readonly int $windEvery,
    ) {
        $problems = [];
        if (array_keys($numbers) !== array_keys($jobs)) {
            $problems[] = sprintf('bounties.jobs must give a count and a pay to each job in config/story.php, in its order: %s.', implode(', ', array_keys($jobs)));
        }
        foreach ($numbers as $id => $job) {
            self::check($problems, sprintf('bounties.jobs.%s.count', $id), $job['count'], 1, self::MAX_COUNT);
            self::check($problems, sprintf('bounties.jobs.%s.pay', $id), $job['pay'], 0, self::MAX_PAY);
        }
        self::check($problems, 'bounties.board_size', $boardSize, 1, max(1, intdiv(count($jobs), 3)));
        self::check($problems, 'second_wind.health_percent', $windHealthPercent, 1, 100);
        self::check($problems, 'second_wind.most_held', $windsHeld, 1, 9);
        self::check($problems, 'second_wind.full_boards', $windEvery, 1, 365);

        if ($problems !== []) {
            throw new SettingsException("The board's numbers in the balance file don't work:\n" . implode("\n", $problems));
        }
    }

    public static function fromBalance(Balance $balance, StoryBook $book): self
    {
        $numbers = [];
        foreach (array_keys($balance->array('bounties.jobs')) as $id) {
            $id = (string) $id;
            $numbers[$id] = [
                'count' => $balance->int('bounties.jobs.' . $id . '.count'),
                'pay' => $balance->int('bounties.jobs.' . $id . '.pay'),
            ];
        }

        return new self(
            $book->bounties,
            $numbers,
            $balance->int('bounties.board_size'),
            $balance->int('second_wind.health_percent'),
            $balance->int('second_wind.most_held'),
            $balance->int('second_wind.full_boards'),
        );
    }

    /**
     * Every job, by id, in config/story.php's order.
     *
     * @return array<string, Job>
     */
    public function jobs(): array
    {
        return $this->jobs;
    }

    public function isJob(string $id): bool
    {
        return isset($this->jobs[$id]);
    }

    public function job(string $id): Job
    {
        return $this->jobs[$id] ?? throw new \InvalidArgumentException(sprintf('No job "%s" in config/story.php.', $id));
    }

    /**
     * How many the job asks for.
     */
    public function count(string $id): int
    {
        return $this->numbers($id)['count'];
    }

    /**
     * The supplies the job pays when it finishes.
     */
    public function pay(string $id): int
    {
        return $this->numbers($id)['pay'];
    }

    /**
     * The board for a game day, like "2026-12-05": the same for everyone.
     *
     * @return list<string>
     */
    public function board(string $gameDay): array
    {
        return BoardPick::jobs(array_keys($this->jobs), $this->boardSize, $gameDay);
    }

    /**
     * True when the full-board day that makes the count $fullBoards gives a second wind: every tenth.
     */
    public function earnsWind(int $fullBoards): bool
    {
        return $fullBoards > 0 && $fullBoards % $this->windEvery === 0;
    }

    /**
     * The health a second wind puts the player back on their feet with: half of full health, at least 1.
     */
    public function windHealth(int $maxHealth): int
    {
        return max(1, intdiv($maxHealth * $this->windHealthPercent, 100));
    }

    /**
     * @return array{count: int, pay: int}
     */
    private function numbers(string $id): array
    {
        return $this->numbers[$id] ?? throw new \InvalidArgumentException(sprintf('No job "%s" in config/story.php.', $id));
    }

    /**
     * @param list<string> $problems
     */
    private static function check(array &$problems, string $key, int $value, int $min, int $max): void
    {
        if ($value < $min || $value > $max) {
            $problems[] = sprintf('%s is %d. It must be %d to %d.', $key, $value, $min, $max);
        }
    }
}
