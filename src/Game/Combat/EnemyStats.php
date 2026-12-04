<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

/**
 * One enemy role's numbers from config/balance.php. XP and supplies are what a win pays on
 * Patrol, before the risk's pay.
 */
final class EnemyStats
{
    public function __construct(
        public readonly int $health,
        public readonly int $attack,
        public readonly int $defense,
        public readonly int $xp,
        public readonly int $supplies,
    ) {
    }

    /**
     * @return array{health: int, attack: int, defense: int, xp: int, supplies: int}
     */
    public function toArray(): array
    {
        return [
            'health' => $this->health,
            'attack' => $this->attack,
            'defense' => $this->defense,
            'xp' => $this->xp,
            'supplies' => $this->supplies,
        ];
    }
}
