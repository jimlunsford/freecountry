<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

use FreeCountry\Game\PatrolEvent;

/**
 * What a patrol can run into from the story: the open set's events the player hasn't found, the
 * share of events that are story events, in percent, and whether the patrol is sure to be a story
 * event: while a step waits for the open set (decision 59), or when the dev tools made it one.
 */
final class StoryChance
{
    /**
     * @param list<PatrolEvent> $events
     * @param bool $next True when the dev tools made the next patrol a story event. Only with events.
     * @param bool $waiting True while a step waits for the open set: a briefing, or City Hall for the
     *     last set. Every patrol is a story event until the set is found. Only with events.
     */
    public function __construct(
        public readonly array $events,
        public readonly int $share,
        public readonly bool $next = false,
        public readonly bool $waiting = false,
    ) {
    }

    /**
     * No story event can come.
     */
    public static function none(): self
    {
        return new self([], 0);
    }

    /**
     * True when the patrol is a story event, with no roll for the event chance or the share.
     */
    public function certain(): bool
    {
        return $this->events !== [] && ($this->next || $this->waiting);
    }
}
