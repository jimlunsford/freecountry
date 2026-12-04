<?php

declare(strict_types=1);

namespace FreeCountry\Game;

/**
 * Health, Attack and Defense added: what levels give a player, or what a level gives an enemy.
 */
final class Growth
{
    public function __construct(
        public readonly int $health = 0,
        public readonly int $attack = 0,
        public readonly int $defense = 0,
    ) {
    }

    /**
     * This growth this many times over, like an enemy's step for every level above 1.
     */
    public function times(int $count): self
    {
        return new self($this->health * $count, $this->attack * $count, $this->defense * $count);
    }

    public function minus(self $other): self
    {
        return new self($this->health - $other->health, $this->attack - $other->attack, $this->defense - $other->defense);
    }

    /**
     * True when nothing grows.
     */
    public function isNothing(): bool
    {
        return $this->health === 0 && $this->attack === 0 && $this->defense === 0;
    }
}
