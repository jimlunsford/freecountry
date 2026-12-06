<?php

declare(strict_types=1);

namespace FreeCountry\Game;

use FreeCountry\Account\Background;
use FreeCountry\Game\Combat\Fighter;
use FreeCountry\Game\Gear\Inventory;

/**
 * One player's game state in their current game day, as PlayerStates read it. Health is health as
 * it stands now, natural healing included.
 */
final class PlayerState
{
    /** The player's level, from their XP. */
    public readonly int $level;

    /** Full health at the player's level, with their background's share. */
    public readonly int $maxHealth;

    /**
     * @param string $gameDay The game day this state is for, like "2026-12-03".
     * @param int $dayOffset Days the dev tools moved this player ahead of the clock. 0 in production.
     * @param PlayerStats $stats The player's level, full health, Attack and Defense.
     * @param int $supplies Supplies carried. A loss takes them all.
     * @param int $xp XP won so far. It keeps counting past the top level.
     * @param int $stashed Supplies in the stash. A loss leaves them alone.
     * @param \DateTimeImmutable|null $healingSince Where natural healing counts from, with the part of
     *     a point still on its way kept. Null when the clock starts again when this state is saved:
     *     health is full or just changed, a fight is open, or the player is out until 0400.
     * @param Inventory $inventory What the player owns, worn and packed, as read with this state.
     *     PlayerStates::save() doesn't store it: gear changes go through Inventories.
     * @param int $fightsWon Wins counted since gear came in, for the gear screen's record.
     * @param bool $dropNextWin The dev tools' "next win drops gear".
     * @param string|null $capturedOn The game day the player last bought Dutch's captured piece,
     *     like "2026-12-05", or null for never. One a game day.
     * @param bool $runOpen True while a boss run is open: the town, gear and the shop wait for it.
     * @param bool $bossGearWaiting True while a boss win's gear waits for room in the pack: the next
     *     patrol and run wait for it (decision 64).
     */
    public function __construct(
        public readonly int $playerId,
        public readonly string $gameDay,
        public readonly int $dayOffset,
        public readonly PlayerStats $stats,
        public readonly int $health,
        public readonly int $supplies,
        public readonly int $patrolsLeft,
        public readonly int $patrolsPerDay,
        public readonly bool $outUntilReset,
        public readonly int $xp = 0,
        public readonly int $stashed = 0,
        public readonly ?\DateTimeImmutable $healingSince = null,
        public readonly Inventory $inventory = new Inventory([], 0),
        public readonly int $fightsWon = 0,
        public readonly bool $dropNextWin = false,
        public readonly ?string $capturedOn = null,
        public readonly bool $runOpen = false,
        public readonly bool $bossGearWaiting = false,
    ) {
        $this->level = $stats->level;
        $this->maxHealth = $stats->maxHealth;
    }

    /**
     * A copy with some values changed. PlayerStates::save() stores it. A change to health starts
     * the healing clock again from the save. New stats come with a level-up.
     */
    public function with(
        ?int $health = null,
        ?int $supplies = null,
        ?int $patrolsLeft = null,
        ?bool $outUntilReset = null,
        ?int $xp = null,
        ?int $stashed = null,
        ?PlayerStats $stats = null,
        ?int $fightsWon = null,
        ?bool $dropNextWin = null,
        ?string $capturedOn = null,
    ): self {
        $health ??= $this->health;

        return new self(
            $this->playerId,
            $this->gameDay,
            $this->dayOffset,
            $stats ?? $this->stats,
            $health,
            $supplies ?? $this->supplies,
            $patrolsLeft ?? $this->patrolsLeft,
            $this->patrolsPerDay,
            $outUntilReset ?? $this->outUntilReset,
            $xp ?? $this->xp,
            $stashed ?? $this->stashed,
            $health === $this->health ? $this->healingSince : null,
            $this->inventory,
            $fightsWon ?? $this->fightsWon,
            $dropNextWin ?? $this->dropNextWin,
            $capturedOn ?? $this->capturedOn,
            $this->runOpen,
            $this->bossGearWaiting,
        );
    }

    /**
     * True when the player bought Dutch's captured piece this game day.
     */
    public function boughtCapturedToday(): bool
    {
        return $this->capturedOn === $this->gameDay;
    }

    /**
     * The background the player picked at sign-up, or null if their account is gone.
     */
    public function background(): ?Background
    {
        return $this->stats->background;
    }

    /**
     * The player's side of a fight, as they stand now.
     */
    public function fighter(): Fighter
    {
        return $this->stats->fighter($this->health, $this->supplies);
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

    /**
     * True at the top level. XP keeps counting there.
     */
    public function isTopLevel(): bool
    {
        return $this->stats->nextMark === null;
    }

    /**
     * XP won since reaching this level.
     */
    public function xpIntoLevel(): int
    {
        return max(0, $this->xp - $this->stats->mark);
    }

    /**
     * The XP between this level's mark and the next one, or 0 at the top level.
     */
    public function xpForLevel(): int
    {
        return $this->stats->nextMark === null ? 0 : max(0, $this->stats->nextMark - $this->stats->mark);
    }

    /**
     * The XP still to win for the next level, or 0 at the top level.
     */
    public function xpToNextLevel(): int
    {
        return $this->stats->nextMark === null ? 0 : max(0, $this->stats->nextMark - $this->xp);
    }
}
