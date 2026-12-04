<?php

declare(strict_types=1);

namespace FreeCountry\Game\Patrol;

/**
 * What a patrol changed for the player: XP won, and supplies and health gained (above 0) or
 * lost (below 0).
 */
final class Changes
{
    public function __construct(
        public readonly int $xp = 0,
        public readonly int $supplies = 0,
        public readonly int $health = 0,
    ) {
    }

    public function isNothing(): bool
    {
        return $this->xp === 0 && $this->supplies === 0 && $this->health === 0;
    }

    public function plus(self $other): self
    {
        return new self($this->xp + $other->xp, $this->supplies + $other->supplies, $this->health + $other->health);
    }
}
