<?php

declare(strict_types=1);

namespace FreeCountry\Game\Gear;

/**
 * What a player fights wearing: the gear tier, the Attack their weapon adds and the Defense their
 * armor adds. Tier 0 is no gear at all.
 */
final class Loadout
{
    public function __construct(
        public readonly int $tier,
        public readonly int $attack,
        public readonly int $defense,
    ) {
    }

    public static function none(): self
    {
        return new self(0, 0, 0);
    }
}
