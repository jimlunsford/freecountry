<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

/**
 * One career's safehouse board (decision 52): the days each job was on the board and the days it
 * was done, the full-board days, what the jobs paid against everything else the days earned, and
 * the days lost. The careful player never uses a second wind (decision 53): the targets are
 * measured without it. It counts the days with no boss run (DaySimulator::career()), and how many
 * it left out.
 */
final class BoardPace
{
    /**
     * @param array<string, int> $onBoard Days each job was on the board, by id.
     * @param array<string, int> $done Days each job was done, by id.
     * @param int $days Days played with a board.
     * @param int $fullBoards Days every job on the board was done.
     * @param int $pay Supplies the jobs paid.
     * @param int $earned Supplies earned from wins, events and Harlan's drops: everything but the board.
     * @param int $daysLost Days that ended in a lost fight.
     * @param int $runDays Days left out because they started with a boss run.
     */
    public function __construct(
        public readonly array $onBoard,
        public readonly array $done,
        public readonly int $days,
        public readonly int $fullBoards,
        public readonly int $pay,
        public readonly int $earned,
        public readonly int $daysLost,
        public readonly int $runDays = 0,
    ) {
    }
}
