<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

/**
 * What a move left behind: the fight as it now stands and the player's side after it.
 */
final class MoveResult
{
    public function __construct(
        public readonly Fight $fight,
        public readonly Fighter $player,
    ) {
    }
}
