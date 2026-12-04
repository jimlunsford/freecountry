<?php

declare(strict_types=1);

namespace FreeCountry\Game\Town;

/**
 * The game turned down a heal or a stash move. Nothing changed.
 */
final class TownRefused extends \RuntimeException
{
    public function __construct(public readonly TownRefusal $refusal)
    {
        parent::__construct('Town action refused: ' . $refusal->value);
    }
}
