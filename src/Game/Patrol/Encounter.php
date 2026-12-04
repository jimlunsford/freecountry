<?php

declare(strict_types=1);

namespace FreeCountry\Game\Patrol;

use FreeCountry\Game\Enemy;
use FreeCountry\Game\PatrolEvent;

/**
 * What a patrol runs into: an event or an enemy. Exactly one of the two is set.
 */
final class Encounter
{
    private function __construct(
        public readonly ?PatrolEvent $event,
        public readonly ?Enemy $enemy,
    ) {
    }

    public static function event(PatrolEvent $event): self
    {
        return new self($event, null);
    }

    public static function fight(Enemy $enemy): self
    {
        return new self(null, $enemy);
    }
}
