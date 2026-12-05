<?php

declare(strict_types=1);

namespace FreeCountry\Game\Shop;

use FreeCountry\Game\Gear\GearItem;

/**
 * One item on Dutch's shelf, for one player: what it costs them, what it costs a player without
 * the mechanic's better trades, and why they can't buy it now into the pack or worn, if so.
 */
final class Offer
{
    /**
     * @param int $price What it costs this player.
     * @param int $plainPrice What it costs a player who isn't a mechanic.
     * @param ShopRefusal|null $toPack Why a buy into the pack is refused now, or null.
     * @param ShopRefusal|null $toWear Why a buy worn is refused now, or null.
     */
    public function __construct(
        public readonly GearItem $item,
        public readonly int $price,
        public readonly int $plainPrice,
        public readonly ?ShopRefusal $toPack,
        public readonly ?ShopRefusal $toWear,
    ) {
    }
}
