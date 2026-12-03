<?php

declare(strict_types=1);

namespace FreeCountry\Game;

/**
 * One choice in an event. It always ends one way, or usually one way and sometimes another.
 */
final class Choice
{
    /**
     * @param Outcome $usually The result every time, or most of the time when $sometimes is set.
     * @param Outcome|null $sometimes The less likely result. Its chance is events.sometimes_percent.
     */
    public function __construct(
        public readonly string $id,
        public readonly Outcome $usually,
        public readonly ?Outcome $sometimes = null,
    ) {
    }

    /**
     * True when the choice can end two ways.
     */
    public function isTwoWay(): bool
    {
        return $this->sometimes !== null;
    }
}
