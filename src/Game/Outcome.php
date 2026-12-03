<?php

declare(strict_types=1);

namespace FreeCountry\Game;

/**
 * One result of an event choice: what it gives, what it costs, or the fight it starts.
 *
 * Each effect is a size or null for none. A result with a fight has no other effect.
 */
final class Outcome
{
    public function __construct(
        public readonly ?Size $gainSupplies = null,
        public readonly ?Size $loseSupplies = null,
        public readonly ?Size $gainHealth = null,
        public readonly ?Size $loseHealth = null,
        public readonly ?string $fight = null,
    ) {
    }

    /**
     * True when nothing happens.
     */
    public function isNothing(): bool
    {
        return !$this->gives() && !$this->costs() && $this->fight === null;
    }

    /**
     * True when the result adds supplies or health.
     */
    public function gives(): bool
    {
        return $this->gainSupplies !== null || $this->gainHealth !== null;
    }

    /**
     * True when the result takes supplies or health.
     */
    public function costs(): bool
    {
        return $this->loseSupplies !== null || $this->loseHealth !== null;
    }
}
