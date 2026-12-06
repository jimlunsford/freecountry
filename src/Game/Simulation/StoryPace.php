<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

/**
 * One career's story path, for the story pace report: when each set of story events was complete,
 * when each step's level came, when each briefing was had, and when each boss run opened, how many
 * days it was tried and when it was won. Times are days from the career's start, by
 * SimulatedPlayer::$clock: day 1 runs from 0 to 1.
 *
 * The steps are Harlan's briefings, in order, then City Hall. Step k waits on set k: briefing k
 * opens once the player has its level and the set, and City Hall opens once they have its level and
 * the last set, after the Bakalar win.
 */
final class StoryPace
{
    /**
     * @param array<int, float> $sets When each set was complete, keyed by set from 1. A set not
     *     complete when the career ended is left out.
     * @param array<int, float> $gates When the player reached each step's level, keyed by step from
     *     1. A level not reached is left out.
     * @param array<int, float> $briefings When each briefing was had, keyed from 1.
     * @param float $end When the career ended: the end of its last day.
     * @param int $drops Supplies the briefings' drops paid.
     * @param array<string, float> $runOpened When each boss run opened, keyed by run id.
     * @param array<string, float> $runWon When each boss run was won, keyed by run id.
     * @param array<string, int> $runTries The days each boss run was tried, keyed by run id.
     */
    public function __construct(
        public readonly array $sets,
        public readonly array $gates,
        public readonly array $briefings,
        public readonly float $end,
        public readonly int $drops,
        public readonly array $runOpened = [],
        public readonly array $runWon = [],
        public readonly array $runTries = [],
    ) {
    }

    /**
     * How long step $step waited for its set, in days: 0 when the set was complete when its level
     * came, and up to the career's end when it never was. Null when the career never reached the
     * level.
     */
    public function wait(int $step): ?float
    {
        $gate = $this->gates[$step] ?? null;
        if ($gate === null) {
            return null;
        }

        return max(0.0, ($this->sets[$step] ?? $this->end) - $gate);
    }

    /**
     * Days from a run opening to its win, or null when it was never won.
     */
    public function runDays(string $run): ?float
    {
        $opened = $this->runOpened[$run] ?? null;
        $won = $this->runWon[$run] ?? null;

        return $opened === null || $won === null ? null : $won - $opened;
    }

    /**
     * The day a time falls on, counted from day 1.
     */
    public static function day(float $clock): int
    {
        return (int) floor($clock) + 1;
    }
}
