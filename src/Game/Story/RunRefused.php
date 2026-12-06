<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

/**
 * A boss run action the game turned down. Nothing changed.
 */
final class RunRefused extends \RuntimeException
{
    public function __construct(public readonly RunRefusal $refusal)
    {
        parent::__construct($refusal->value);
    }
}
