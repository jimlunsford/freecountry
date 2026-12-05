<?php

declare(strict_types=1);

namespace FreeCountry\Game\Shop;

use FreeCountry\Game\Gear\GearItem;

/**
 * What a buy at Dutch's did: the item, what it cost and where the supplies came from, carried first,
 * then the stash. Worn or packed, and what came off when it was worn.
 */
final class Purchase
{
    public function __construct(
        public readonly GearItem $item,
        public readonly int $cost,
        public readonly int $fromCarried,
        public readonly int $fromStash,
        public readonly bool $worn,
        public readonly ?GearItem $off,
    ) {
    }
}
