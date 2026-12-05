<?php

declare(strict_types=1);

namespace FreeCountry\Game\Patrol;

/**
 * The gear a win dropped: the item's id in config/gear.php, and what the player did with it.
 */
final class Drop
{
    public function __construct(
        public readonly string $itemId,
        public readonly DropStatus $status = DropStatus::Waiting,
    ) {
    }

    /**
     * True until the player wears it, packs it or leaves it.
     */
    public function isWaiting(): bool
    {
        return $this->status === DropStatus::Waiting;
    }

    public function with(DropStatus $status): self
    {
        return new self($this->itemId, $status);
    }
}
