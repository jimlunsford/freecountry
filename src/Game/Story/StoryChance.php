<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

use FreeCountry\Game\PatrolEvent;

/**
 * What a patrol can run into from the story: the open set's events the player hasn't found, the
 * share of events that are story events, in percent, and whether the dev tools made this patrol a
 * story event.
 */
final class StoryChance
{
    /**
     * @param list<PatrolEvent> $events
     * @param bool $next True when the dev tools made the next patrol a story event. Only with events.
     */
    public function __construct(
        public readonly array $events,
        public readonly int $share,
        public readonly bool $next = false,
    ) {
    }

    /**
     * No story event can come.
     */
    public static function none(): self
    {
        return new self([], 0);
    }
}
