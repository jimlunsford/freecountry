<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

/**
 * How much enemies have grown against a player of one level: their health and Attack as a percent
 * of their level 1 numbers. 100 is no growth.
 */
final class EnemyGrowth
{
    public function __construct(
        public readonly int $healthPercent = 100,
        public readonly int $attackPercent = 100,
    ) {
    }
}
