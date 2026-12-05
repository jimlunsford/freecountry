<?php

declare(strict_types=1);

namespace FreeCountry\Game\Shop;

use FreeCountry\Game\Gear\GearItem;

/**
 * What a sale to Dutch did: the item that went, and what he paid, into carried supplies.
 */
final class Sale
{
    public function __construct(
        public readonly GearItem $item,
        public readonly int $paid,
    ) {
    }
}
