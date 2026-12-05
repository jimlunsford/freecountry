<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

/**
 * One target, checked against a simulator run.
 */
final class TargetCheck
{
    /**
     * @param bool $outOfReach A target no number the game's content allows can reach, which
     *     docs/decisions.md explains. bin/simulate shows a miss of it as out of reach, and doesn't
     *     count it as missed. It still shows when it holds.
     */
    public function __construct(
        public readonly string $target,
        public readonly string $goal,
        public readonly string $result,
        public readonly bool $holds,
        public readonly bool $outOfReach = false,
    ) {
    }

    /**
     * A miss that counts: the target doesn't hold and isn't out of reach.
     */
    public function missed(): bool
    {
        return !$this->holds && !$this->outOfReach;
    }

    /**
     * The target's verdict, as the targets table shows it.
     */
    public function verdict(): string
    {
        return match (true) {
            $this->holds => 'Yes',
            $this->outOfReach => 'Out of reach',
            default => 'No',
        };
    }
}
