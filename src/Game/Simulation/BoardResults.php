<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

/**
 * The safehouse board over many careers of one play style (decisions 52 and 53): how often each job
 * is done on the days it is up, how often the whole board is, and what the jobs pay against a day's
 * supplies. Then, from the full-board days, how many days pass between second winds, and the share
 * of lost days second winds would save, had the player used every one (for information only).
 *
 * The second wind's numbers are the pace once a player plays every day, worked out from the rates:
 * a career is too short to show it. A Hunter's reaches level 10 in about two weeks, and the first
 * second wind takes ten full boards (second_wind.full_boards).
 */
final class BoardResults
{
    /**
     * @param array<string, float> $finishRate Each job's days done over its days on the board, 0 to
     *     1, by id.
     * @param array<string, int> $onBoard Days each job was on the board, over every career, by id.
     * @param float $fullRate Full-board days over days played, 0 to 1.
     * @param float $payPerDay Supplies the jobs paid a day.
     * @param float $earnedPerDay Supplies earned a day from wins, events and Harlan's drops.
     * @param float $lossRate Days lost over days played, 0 to 1.
     * @param float $runDays Days left out a career, on average, because they started with a boss run.
     */
    public function __construct(
        public readonly array $finishRate,
        public readonly array $onBoard,
        public readonly float $fullRate,
        public readonly float $payPerDay,
        public readonly float $earnedPerDay,
        public readonly float $lossRate,
        public readonly float $runDays = 0.0,
    ) {
    }

    /**
     * @param non-empty-list<BoardPace> $paces
     */
    public static function from(array $paces): self
    {
        $onBoard = [];
        $done = [];
        $days = $full = $pay = $earned = $lost = $runDays = 0;
        foreach ($paces as $pace) {
            foreach ($pace->onBoard as $job => $count) {
                $onBoard[$job] = ($onBoard[$job] ?? 0) + $count;
            }
            foreach ($pace->done as $job => $count) {
                $done[$job] = ($done[$job] ?? 0) + $count;
            }
            $days += $pace->days;
            $full += $pace->fullBoards;
            $pay += $pace->pay;
            $earned += $pace->earned;
            $lost += $pace->daysLost;
            $runDays += $pace->runDays;
        }

        $finishRate = [];
        foreach ($onBoard as $job => $count) {
            $finishRate[$job] = $count > 0 ? ($done[$job] ?? 0) / $count : 0.0;
        }

        return new self(
            $finishRate,
            $onBoard,
            $days > 0 ? $full / $days : 0.0,
            $days > 0 ? $pay / $days : 0.0,
            $days > 0 ? $earned / $days : 0.0,
            $days > 0 ? $lost / $days : 0.0,
            $runDays / count($paces),
        );
    }

    /**
     * A job's finish rate, 0 when it was never on the board.
     */
    public function rate(string $job): float
    {
        return $this->finishRate[$job] ?? 0.0;
    }

    /**
     * The jobs' pay against a day's supplies from everything else, 0 to 1.
     */
    public function payShare(): float
    {
        return $this->earnedPerDay > 0 ? $this->payPerDay / $this->earnedPerDay : 0.0;
    }

    /**
     * Days between second winds, when every $every-th full board gives one. INF with no full board.
     */
    public function daysBetweenWinds(int $every): float
    {
        return $this->fullRate > 0 ? $every / $this->fullRate : INF;
    }

    /**
     * Second winds a week, when every $every-th full board gives one.
     */
    public function windsPerWeek(int $every): float
    {
        return $every > 0 ? 7 * $this->fullRate / $every : 0.0;
    }

    /**
     * Lost days a week.
     */
    public function lostPerWeek(): float
    {
        return 7 * $this->lossRate;
    }

    /**
     * The share of lost days second winds would save, had the player used every one, 0 to 1: one
     * lost day each, so the second winds a week over the lost days a week, and never more than all.
     * It is the most they could save: it leaves out that a player holds only so many, and that one
     * can come after the loss it was needed for.
     */
    public function savedShare(int $every): float
    {
        $lost = $this->lostPerWeek();

        return $lost > 0 ? min(1.0, $this->windsPerWeek($every) / $lost) : 0.0;
    }
}
