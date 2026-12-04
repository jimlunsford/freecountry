<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

/**
 * One target, checked against a simulator run.
 */
final class TargetCheck
{
    public function __construct(
        public readonly string $target,
        public readonly string $goal,
        public readonly string $result,
        public readonly bool $holds,
    ) {
    }
}
