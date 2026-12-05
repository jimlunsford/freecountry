<?php

declare(strict_types=1);

namespace FreeCountry\Game\Shop;

/**
 * Dutch turned down a buy or a sell. Nothing changed.
 */
final class ShopRefused extends \RuntimeException
{
    public function __construct(public readonly ShopRefusal $refusal)
    {
        parent::__construct('Shop action refused: ' . $refusal->value);
    }
}
