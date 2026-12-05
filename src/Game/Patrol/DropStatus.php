<?php

declare(strict_types=1);

namespace FreeCountry\Game\Patrol;

/**
 * Where a win's drop stands: waiting on the result screen until the player wears it, packs it or
 * leaves it. A new patrol waits for that, so a drop is never lost unless the player leaves it.
 */
enum DropStatus: string
{
    case Waiting = 'waiting';
    case Worn = 'worn';
    case Packed = 'packed';
    case Left = 'left';
}
