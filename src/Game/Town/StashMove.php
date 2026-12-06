<?php

declare(strict_types=1);

namespace FreeCountry\Game\Town;

use FreeCountry\Game\Board\BoardNews;
use FreeCountry\Game\PlayerState;

/**
 * A move to or from the stash: the player's day after it, and what it did on the safehouse board.
 */
final class StashMove
{
    public function __construct(
        public readonly PlayerState $state,
        public readonly BoardNews $board = new BoardNews(),
    ) {
    }
}
