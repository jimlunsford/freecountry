<?php

declare(strict_types=1);

namespace FreeCountry\Game;

/**
 * One enemy's game logic. Its words live in the content folder, in dialogue/<id>.json.
 */
final class Enemy
{
    public function __construct(
        public readonly string $id,
        public readonly Faction $faction,
        public readonly Role $role,
    ) {
    }
}
