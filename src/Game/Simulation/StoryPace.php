<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

/**
 * One career's story path, for the story pace report: when each set of story events was complete,
 * when each step's level came, and when each briefing was had. Times are days from the career's
 * start, by SimulatedPlayer::$clock: day 1 runs from 0 to 1.
 *
 * The steps are Harlan's briefings, in order, then City Hall. Step k waits on set k: briefing k
 * opens once the player has its level and the set, and City Hall, built in Phase 4, prompt 3, opens
 * once they have its level and the last set, after the Bakalar win.
 */
final class StoryPace
{
    /**
     * @param array<int, float> $sets When each set was complete, keyed by set from 1. A set not
     *     complete when the career ended is left out.
     * @param array<int, float> $gates When the player reached each step's level, keyed by step from
     *     1. A level not reached is left out.
     * @param array<int, float> $briefings When each briefing was had, keyed from 1.
     * @param float|null $bakalar When Bakalar fell, by the stand-in, or null.
     * @param float $end When the career ended: the end of its last day.
     * @param int $drops Supplies the briefings' drops paid.
     */
    public function __construct(
        public readonly array $sets,
        public readonly array $gates,
        public readonly array $briefings,
        public readonly ?float $bakalar,
        public readonly float $end,
        public readonly int $drops,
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
     * The day a time falls on, counted from day 1.
     */
    public static function day(float $clock): int
    {
        return (int) floor($clock) + 1;
    }
}
