<?php

declare(strict_types=1);

namespace FreeCountry\Game;

/**
 * One player's game state in their current game day, as PlayerStates read it. Health is health as
 * it stands now, natural healing included.
 */
final class PlayerState
{
    /**
     * @param string $gameDay The game day this state is for, like "2026-12-03".
     * @param int $dayOffset Days the dev tools moved this player ahead of the clock. 0 in production.
     * @param int $supplies Supplies carried. A loss takes them all.
     * @param int $xp XP won so far. Stored now; levels come in Phase 3.
     * @param int $stashed Supplies in the stash. A loss leaves them alone.
     * @param \DateTimeImmutable|null $healingSince Where natural healing counts from, with the part of
     *     a point still on its way kept. Null when the clock starts again when this state is saved:
     *     health is full or just changed, a fight is open, or the player is out until 0400.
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
        public readonly int $stashed = 0,
        public readonly ?\DateTimeImmutable $healingSince = null,
    ) {
    }

    /**
     * A copy with some values changed. PlayerStates::save() stores it. A change to health starts
     * the healing clock again from the save.
     */
    public function with(
        ?int $health = null,
        ?int $supplies = null,
        ?int $patrolsLeft = null,
        ?bool $outUntilReset = null,
        ?int $xp = null,
        ?int $stashed = null,
    ): self {
        $health ??= $this->health;

        return new self(
            $this->playerId,
            $this->gameDay,
            $this->dayOffset,
            $this->level,
            $health,
            $this->maxHealth,
            $supplies ?? $this->supplies,
            $patrolsLeft ?? $this->patrolsLeft,
            $this->patrolsPerDay,
            $outUntilReset ?? $this->outUntilReset,
            $xp ?? $this->xp,
            $stashed ?? $this->stashed,
            $health === $this->health ? $this->healingSince : null,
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

    /**
     * Health still missing.
     */
    public function missingHealth(): int
    {
        return max(0, $this->maxHealth - $this->health);
    }
}
