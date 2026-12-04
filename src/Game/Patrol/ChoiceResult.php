<?php

declare(strict_types=1);

namespace FreeCountry\Game\Patrol;

use FreeCountry\Game\Outcome;

/**
 * How an event choice ended: its usual result, or its "sometimes" result.
 */
final class ChoiceResult
{
    /**
     * @param bool $spotted True when a cop spotted an ambush: the "sometimes" result was a fight,
     *     and they got the usual result instead.
     */
    public function __construct(
        public readonly Outcome $outcome,
        public readonly bool $sometimes,
        public readonly bool $spotted = false,
    ) {
    }
}
