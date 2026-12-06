<?php

declare(strict_types=1);

namespace FreeCountry\Game\Patrol;

use FreeCountry\Game\Board\BoardNews;
use FreeCountry\Game\Combat\Fight;

/**
 * A player's latest patrol: open, or over with its result. One a player, in the patrols table.
 */
final class Patrol
{
    /**
     * @param int $serial Counts the player's patrols. Forms carry it, so a form for an earlier
     *     patrol can never act on this one.
     * @param string|null $eventId The event, when the patrol ran into one.
     * @param string|null $choiceId The player's choice in the event, once made.
     * @param bool $sometimes True when the choice ended its less likely way.
     * @param Fight|null $fight The fight, when the patrol ran into an enemy or an event turned into one.
     * @param Changes $changes What the patrol changed, once it is over.
     * @param LevelUp|null $levelUp The level-up a win brought, for the banner.
     * @param Drop|null $drop The gear a win dropped, and what the player did with it.
     * @param bool $story True when the event is a story event, from config/story.php.
     * @param BoardNews $board What the patrol did on the safehouse board: the jobs it finished, their
     *     pay, and a second wind a full board gave.
     */
    public function __construct(
        public readonly int $playerId,
        public readonly int $serial,
        public readonly Risk $risk,
        public readonly PatrolStatus $status,
        public readonly ?string $eventId,
        public readonly ?string $choiceId,
        public readonly bool $sometimes,
        public readonly ?Fight $fight,
        public readonly Changes $changes,
        public readonly \DateTimeImmutable $startedAt,
        public readonly \DateTimeImmutable $updatedAt,
        public readonly ?LevelUp $levelUp = null,
        public readonly ?Drop $drop = null,
        public readonly bool $story = false,
        public readonly BoardNews $board = new BoardNews(),
    ) {
    }

    /**
     * True when a win's drop waits for the player to wear it, pack it or leave it.
     */
    public function dropWaiting(): bool
    {
        return $this->status === PatrolStatus::Won && $this->drop !== null && $this->drop->isWaiting();
    }

    public function isOpen(): bool
    {
        return $this->status->isOpen();
    }
}
