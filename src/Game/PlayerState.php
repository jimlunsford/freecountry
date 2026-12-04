<?php

declare(strict_types=1);

namespace FreeCountry\Game;

/**
 * One player's game state in their current game day, as PlayerStates read it.
 */
final class PlayerState
{
    /**
     * @param string $gameDay The game day this state is for, like "2026-12-03".
     * @param int $dayOffset Days the dev tools moved this player ahead of the clock. 0 in production.
     * @param int $xp XP won so far. Stored now; levels come in Phase 3.
     */
    public function __construct(
        public readonly int $playerId,
        public readonly string $gameDay,
        public readonly int $dayOffset,
        public readonly int $level,
        public readonly int $health,
        public readonly int $maxHealth,
        public readonly int $supplies,
        public readonly int $patrolsLeft,
        public readonly int $patrolsPerDay,
        public readonly bool $outUntilReset,
        public readonly int $xp = 0,
    ) {
    }

    /**
     * A copy with some values changed. PlayerStates::save() stores it.
     */
    public function with(
        ?int $health = null,
        ?int $supplies = null,
        ?int $patrolsLeft = null,
        ?bool $outUntilReset = null,
        ?int $xp = null,
    ): self {
        return new self(
            $this->playerId,
            $this->gameDay,
            $this->dayOffset,
            $this->level,
            $health ?? $this->health,
            $this->maxHealth,
            $supplies ?? $this->supplies,
            $patrolsLeft ?? $this->patrolsLeft,
            $this->patrolsPerDay,
            $outUntilReset ?? $this->outUntilReset,
            $xp ?? $this->xp,
        );
    }

    /**
     * True when the player can't start a patrol for a reason that lasts the day: locked out
     * until the reset, or no patrols left.
     */
    public function isDoneForTheDay(): bool
    {
        return $this->outUntilReset || $this->patrolsLeft <= 0;
    }
}
