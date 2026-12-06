<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

/**
 * The story pace over many careers of one play style: for each step, the average day its set was
 * complete and its level came, how often the step waited for its set, and for how long. Then each
 * boss run: how many days it was tried and how long it took from its opening to its win (RunPace).
 *
 * The steps are Harlan's briefings, in order, then City Hall (StoryPace).
 */
final class StoryResults
{
    /**
     * @param int<1, max> $careers
     * @param array<int, int> $levels Each step's level, keyed by step from 1.
     * @param array<int, float> $setDay The average day each set was complete, keyed by set, over
     *     the careers that completed it.
     * @param array<int, int> $setsDone How many careers completed each set.
     * @param array<int, float> $gateDay The average day each step's level came, over the careers
     *     that reached it.
     * @param array<int, int> $gatesReached How many careers reached each step's level.
     * @param array<int, float> $waitShare The share of careers that reached each step's level where
     *     the step waited for its set, 0 to 1.
     * @param array<int, float> $wait How long a step waited when it did, in days, on average.
     * @param array<int, float> $longest The longest wait, in days.
     * @param float $drops Supplies the briefings' drops paid a career, on average.
     * @param array<string, RunPace> $runs Each boss run, keyed by run id, in order.
     */
    public function __construct(
        public readonly int $careers,
        public readonly array $levels,
        public readonly array $setDay,
        public readonly array $setsDone,
        public readonly array $gateDay,
        public readonly array $gatesReached,
        public readonly array $waitShare,
        public readonly array $wait,
        public readonly array $longest,
        public readonly float $drops,
        public readonly array $runs = [],
    ) {
    }

    /**
     * The last run: the day it was won is the day Columbus is freed. Null without runs.
     */
    public function freed(): ?RunPace
    {
        return $this->runs === [] ? null : $this->runs[array_key_last($this->runs)];
    }

    /**
     * @param non-empty-list<StoryPace> $paces
     * @param array<int, int> $levels Each step's level, keyed by step from 1.
     * @param list<string> $runs The boss runs, by id, in order.
     */
    public static function from(array $paces, array $levels, array $runs = []): self
    {
        $count = count($paces);
        $setDay = $setsDone = $gateDay = $gatesReached = $waitShare = $wait = $longest = [];
        foreach ($levels as $step => $level) {
            $sets = $gates = $waits = 0;
            $setSum = $gateSum = $waitSum = $most = 0.0;
            foreach ($paces as $pace) {
                $set = $pace->sets[$step] ?? null;
                if ($set !== null) {
                    $sets++;
                    $setSum += StoryPace::day($set);
                }
                $gate = $pace->gates[$step] ?? null;
                $length = $pace->wait($step);
                if ($gate === null || $length === null) {
                    continue;
                }
                $gates++;
                $gateSum += StoryPace::day($gate);
                if ($length > 0.0) {
                    $waits++;
                    $waitSum += $length;
                    $most = max($most, $length);
                }
            }
            $setsDone[$step] = $sets;
            $gatesReached[$step] = $gates;
            if ($sets > 0) {
                $setDay[$step] = $setSum / $sets;
            }
            if ($gates > 0) {
                $gateDay[$step] = $gateSum / $gates;
                $waitShare[$step] = $waits / $gates;
            }
            $wait[$step] = $waits > 0 ? $waitSum / $waits : 0.0;
            $longest[$step] = $most;
        }

        return new self(
            max(1, $count),
            $levels,
            $setDay,
            $setsDone,
            $gateDay,
            $gatesReached,
            $waitShare,
            $wait,
            $longest,
            array_sum(array_map(static fn (StoryPace $pace): int => $pace->drops, $paces)) / $count,
            array_combine($runs, array_map(static fn (string $run): RunPace => RunPace::from($run, $paces), $runs)),
        );
    }
}
