<?php

declare(strict_types=1);

namespace FreeCountry\Game\Gear;

/**
 * Where an item is worn. A player wears one item in each slot: a weapon adds Attack, armor adds
 * Defense, and kit works through a move (see KitKind).
 */
enum Slot: string
{
    case Weapon = 'weapon';
    case Armor = 'armor';
    case Kit = 'kit';

    public function label(): string
    {
        return match ($this) {
            self::Weapon => 'Weapon',
            self::Armor => 'Armor',
            self::Kit => 'Kit',
        };
    }
}
