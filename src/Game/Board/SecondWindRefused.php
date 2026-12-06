<?php

declare(strict_types=1);

namespace FreeCountry\Game\Board;

/**
 * A second wind the game turned down. Nothing changed.
 */
final class SecondWindRefused extends \RuntimeException
{
    public function __construct(public readonly SecondWindRefusal $refusal)
    {
        parent::__construct('Second wind refused: ' . $refusal->value);
    }
}
