<?php

declare(strict_types=1);

namespace FreeCountry\Game\Patrol;

/**
 * The game turned down a patrol action. Nothing changed.
 */
final class PatrolRefused extends \RuntimeException
{
    public function __construct(public readonly Refusal $refusal)
    {
        parent::__construct('Patrol action refused: ' . $refusal->value);
    }
}
