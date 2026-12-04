<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

/**
 * The player's side of a fight: health, carried supplies for bandages, Attack and Defense.
 */
final class Fighter
{
    public function __construct(
        public readonly int $health,
        public readonly int $maxHealth,
        public readonly int $supplies,
        public readonly int $attack,
        public readonly int $defense,
    ) {
    }

    public function with(int $health, int $supplies): self
    {
        return new self($health, $this->maxHealth, $supplies, $this->attack, $this->defense);
    }
}
