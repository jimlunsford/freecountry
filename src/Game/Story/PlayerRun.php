<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

use FreeCountry\Game\Board\BoardNews;
use FreeCountry\Game\Board\WindNews;
use FreeCountry\Game\Combat\Fight;
use FreeCountry\Game\Patrol\Changes;
use FreeCountry\Game\Patrol\Drop;
use FreeCountry\Game\Patrol\DropStatus;
use FreeCountry\Game\Patrol\LevelUp;

/**
 * A player's boss run, as player_runs stores it: the run they are on or played last, the step they
 * stand on, the step's fight, and once it ended what it did: the XP and supplies, the level-up, the
 * boss gear and the second wind a win gave, or the supplies a loss took. What its latest finished
 * fight did on the board too.
 */
final class PlayerRun
{
    /**
     * @param int $serial Counts the player's run actions. Every run form carries it.
     * @param int $step The step the player stands on, from 0 (BossRun).
     * @param Fight|null $fight The step's fight, from its start until the player moves on from it.
     * @param bool $nextSignature The dev tools' "the next boss turn is the signature move", for a boss
     *     fight that hasn't started yet.
     * @param Changes $changes What the run's end did: a win's XP and supplies, or a loss's supplies.
     * @param Drop|null $gear The boss gear a win gave, and where it went.
     * @param WindNews|null $wind The second wind a win gave, or the "holding two" news.
     * @param BoardNews $board What the latest finished fight did on the board.
     */
    public function __construct(
        public readonly int $playerId,
        public readonly string $runId,
        public readonly int $serial,
        public readonly RunStatus $status,
        public readonly int $step,
        public readonly ?Fight $fight,
        public readonly bool $nextSignature,
        public readonly Changes $changes,
        public readonly ?LevelUp $levelUp,
        public readonly ?Drop $gear,
        public readonly ?WindNews $wind,
        public readonly BoardNews $board,
        public readonly \DateTimeImmutable $startedAt,
        public readonly \DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * A new run, on its first card.
     */
    public static function start(int $playerId, string $runId, int $serial, \DateTimeImmutable $now): self
    {
        return new self($playerId, $runId, $serial, RunStatus::Open, 0, null, false, new Changes(), null, null, null, BoardNews::none(), $now, $now);
    }

    public function isOpen(): bool
    {
        return $this->status === RunStatus::Open;
    }

    /**
     * True while a win's boss gear waits for room in the pack (decision 64).
     */
    public function gearWaiting(): bool
    {
        return $this->gear !== null && $this->gear->status === DropStatus::Waiting;
    }

    /**
     * The same run, changed. Pass $fight false to clear the fight.
     */
    public function with(
        \DateTimeImmutable $now,
        ?int $serial = null,
        ?RunStatus $status = null,
        ?int $step = null,
        Fight|false|null $fight = null,
        ?bool $nextSignature = null,
        ?Changes $changes = null,
        ?LevelUp $levelUp = null,
        ?Drop $gear = null,
        ?WindNews $wind = null,
        ?BoardNews $board = null,
    ): self {
        return new self(
            $this->playerId,
            $this->runId,
            $serial ?? $this->serial,
            $status ?? $this->status,
            $step ?? $this->step,
            $fight === false ? null : ($fight ?? $this->fight),
            $nextSignature ?? $this->nextSignature,
            $changes ?? $this->changes,
            $levelUp ?? $this->levelUp,
            $gear ?? $this->gear,
            $wind ?? $this->wind,
            $board ?? $this->board,
            $this->startedAt,
            $now,
        );
    }
}
