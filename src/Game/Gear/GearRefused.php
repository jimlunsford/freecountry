<?php

declare(strict_types=1);

namespace FreeCountry\Game\Gear;

/**
 * The game turned down a gear action. Nothing changed.
 */
final class GearRefused extends \RuntimeException
{
    public function __construct(public readonly GearRefusal $refusal)
    {
        parent::__construct('Gear action refused: ' . $refusal->value);
    }
}
