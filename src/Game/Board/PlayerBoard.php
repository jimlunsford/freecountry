<?php

declare(strict_types=1);

namespace FreeCountry\Game\Board;

/**
 * A player's board on a game day: the day's jobs, the progress on each and which are done, and the
 * second winds they hold. Read from player_board and player_bounties (Boards).
 */
final class PlayerBoard
{
    /**
     * @param list<string> $jobs The day's jobs, by id, in the board's order.
     * @param array<string, int> $progress Each job's progress, by id. A job that has counted nothing
     *     yet is left out.
     * @param list<string> $done The jobs done and paid, by id.
     * @param int $fullBoards Days the player finished every job on the board, in all.
     * @param int $secondWinds Second winds held.
     * @param string|null $secondWindOn The game day the player last used a second wind.
     * @param bool $devBoard True when the dev tools set the day's board.
     */
    public function __construct(
        public readonly int $playerId,
        public readonly string $gameDay,
        public readonly array $jobs,
        public readonly array $progress = [],
        public readonly array $done = [],
        public readonly int $fullBoards = 0,
        public readonly int $secondWinds = 0,
        public readonly ?string $secondWindOn = null,
        public readonly bool $devBoard = false,
    ) {
    }

    public function progress(string $job): int
    {
        return $this->progress[$job] ?? 0;
    }

    public function isDone(string $job): bool
    {
        return in_array($job, $this->done, true);
    }

    /**
     * How many of the day's jobs are done.
     */
    public function doneCount(): int
    {
        return count(array_intersect($this->jobs, $this->done));
    }

    /**
     * True when every job on the day's board is done.
     */
    public function isFull(): bool
    {
        return $this->jobs !== [] && $this->doneCount() === count($this->jobs);
    }

    /**
     * True when the player used a second wind this game day.
     */
    public function usedWindToday(): bool
    {
        return $this->secondWindOn === $this->gameDay;
    }

    /**
     * The same board with some things changed. $secondWindOn false keeps it as it is.
     *
     * @param array<string, int>|null $progress
     * @param list<string>|null $done
     * @param list<string>|null $jobs
     */
    public function with(
        ?array $progress = null,
        ?array $done = null,
        ?int $fullBoards = null,
        ?int $secondWinds = null,
        string|false|null $secondWindOn = false,
        ?array $jobs = null,
        ?bool $devBoard = null,
    ): self {
        return new self(
            $this->playerId,
            $this->gameDay,
            $jobs ?? $this->jobs,
            $progress ?? $this->progress,
            $done ?? $this->done,
            $fullBoards ?? $this->fullBoards,
            $secondWinds ?? $this->secondWinds,
            $secondWindOn === false ? $this->secondWindOn : $secondWindOn,
            $devBoard ?? $this->devBoard,
        );
    }
}
