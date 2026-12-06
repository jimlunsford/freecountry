<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

/**
 * Where a player's boss run stands: open while it goes on, then won or lost. A run ends only in a
 * win or a loss.
 */
enum RunStatus: string
{
    case Open = 'open';
    case Won = 'won';
    case Lost = 'lost';
}
