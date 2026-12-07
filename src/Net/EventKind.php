<?php

declare(strict_types=1);

namespace FreeCountry\Net;

/**
 * A kind of event post, as config/net.php records it: the moment that makes one, a level-up or a run
 * won. Its lines are in the content's dialogue/event-posts.json, in the list named by its id with
 * underscores for hyphens.
 */
final class EventKind
{
    public function __construct(
        public readonly string $id,
        public readonly Moment $when,
        public readonly ?string $run,
    ) {
    }

    /**
     * Its line list in dialogue/event-posts.json: the id with underscores for hyphens.
     */
    public function lines(): string
    {
        return NetBook::listName($this->id);
    }
}
