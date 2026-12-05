<?php

declare(strict_types=1);

namespace FreeCountry\Game\Patrol;

use FreeCountry\Game\Enemy;
use FreeCountry\Game\PatrolEvent;

/**
 * What a patrol runs into: an event or an enemy. Exactly one of the two is set. A story event is an
 * event from the story path (config/story.php), in place of a normal one.
 */
final class Encounter
{
    private function __construct(
        public readonly ?PatrolEvent $event,
        public readonly ?Enemy $enemy,
        public readonly bool $story = false,
    ) {
    }

    public static function event(PatrolEvent $event, bool $story = false): self
    {
        return new self($event, null, $story);
    }

    public static function fight(Enemy $enemy): self
    {
        return new self(null, $enemy);
    }
}
