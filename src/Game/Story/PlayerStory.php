<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

use FreeCountry\Game\Combat\Fight;

/**
 * Where a player stands on the story path: invasion night, the briefings they have had, the story
 * events they have found, and the "Bakalar beaten" flag. Stored in player_story and
 * player_story_events. A player with no row hasn't started invasion night.
 *
 * What follows from it, like the open set, the briefing that is due and the current order, comes
 * from StoryRules, so nothing is stored twice.
 */
final class PlayerStory
{
    /**
     * @param int $serial Counts the player's story actions. Every story form carries it.
     * @param int $nightStep The step of invasion night the player is on, counting from 0.
     * @param Fight|null $nightFight The guided fight, once it has started.
     * @param bool $nightDone True once the player has reported in.
     * @param int $briefingsHad Harlan's briefings the player has opened, in order.
     * @param bool $bakalarBeaten The first boss run is won: it opens the last set, and the
     *     town's loudspeaker plays the after-bakalar set.
     * @param bool $next The dev tools' "the next patrol is a story event".
     * @param list<string> $found The story events the player has found, in the order they found them.
     * @param bool $cityHallBeaten The City Hall run is won: Columbus is freed for this player.
     */
    public function __construct(
        public readonly int $playerId,
        public readonly int $serial,
        public readonly int $nightStep,
        public readonly ?Fight $nightFight,
        public readonly bool $nightDone,
        public readonly int $briefingsHad,
        public readonly bool $bakalarBeaten,
        public readonly bool $next,
        public readonly array $found,
        public readonly bool $cityHallBeaten = false,
    ) {
    }

    /**
     * A player who hasn't started invasion night.
     */
    public static function fresh(int $playerId): self
    {
        return new self($playerId, 0, 0, null, false, 0, false, false, []);
    }

    public function hasFound(string $eventId): bool
    {
        return in_array($eventId, $this->found, true);
    }

    /**
     * The same story with the fields given changed, and the serial one higher: every change is a
     * new story action. Pass $nightFight false to clear the fight.
     *
     * @param list<string>|null $found
     */
    public function with(
        ?int $nightStep = null,
        Fight|false|null $nightFight = null,
        ?bool $nightDone = null,
        ?int $briefingsHad = null,
        ?bool $bakalarBeaten = null,
        ?bool $next = null,
        ?array $found = null,
        ?bool $cityHallBeaten = null,
    ): self {
        return new self(
            $this->playerId,
            $this->serial + 1,
            $nightStep ?? $this->nightStep,
            $nightFight === false ? null : $nightFight ?? $this->nightFight,
            $nightDone ?? $this->nightDone,
            $briefingsHad ?? $this->briefingsHad,
            $bakalarBeaten ?? $this->bakalarBeaten,
            $next ?? $this->next,
            $found ?? $this->found,
            $cityHallBeaten ?? $this->cityHallBeaten,
        );
    }
}
