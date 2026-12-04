<?php

declare(strict_types=1);

namespace FreeCountry\Game\Patrol;

use FreeCountry\Game\Outcome;

/**
 * How an event choice ended: its usual result, or its "sometimes" result.
 */
final class ChoiceResult
{
    public function __construct(
        public readonly Outcome $outcome,
        public readonly bool $sometimes,
    ) {
    }
}
