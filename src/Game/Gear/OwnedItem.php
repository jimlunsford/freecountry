<?php

declare(strict_types=1);

namespace FreeCountry\Game\Gear;

/**
 * One item a player owns: a row in player_gear. A player can own two of the same item, so forms
 * name an item by its row id, and carry its item id too, to check the page wasn't out of date.
 */
final class OwnedItem
{
    /**
     * @param int $id The row id.
     * @param bool $worn True when it is worn, in its slot. False for the pack.
     */
    public function __construct(
        public readonly int $id,
        public readonly GearItem $item,
        public readonly bool $worn,
    ) {
    }
}
