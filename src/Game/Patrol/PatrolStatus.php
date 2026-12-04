<?php

declare(strict_types=1);

namespace FreeCountry\Game\Patrol;

/**
 * Where a patrol stands. An event waits for a choice and a fight for moves; the rest are over.
 */
enum PatrolStatus: string
{
    /** An event waits for the player's choice. */
    case Event = 'event';

    /** A fight is open. */
    case Fight = 'fight';

    /** An event ended without a fight. */
    case Done = 'done';

    case Won = 'won';
    case Lost = 'lost';
    case FellBack = 'fell-back';

    public function isOpen(): bool
    {
        return $this === self::Event || $this === self::Fight;
    }
}
