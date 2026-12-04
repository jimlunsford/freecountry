<?php

declare(strict_types=1);

namespace FreeCountry\Game\Patrol;

/**
 * A level-up a win brought: the player's level before the win and after it. A win that crosses
 * two marks is one level-up, to the higher level.
 */
final class LevelUp
{
    public function __construct(
        public readonly int $from,
        public readonly int $to,
    ) {
        if ($from < 1 || $to <= $from) {
            throw new \InvalidArgumentException(sprintf('A level-up goes up: %d to %d.', $from, $to));
        }
    }
}
