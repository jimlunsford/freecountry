<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

/**
 * How a simulated player spreads a day's patrols: all in one sitting with no natural healing, the
 * worst case the targets use, or in two sittings with a gap between them for natural healing.
 */
enum Sittings: string
{
    case One = 'one';
    case Two = 'two';

    /** The second sitting starts this many minutes after the first ends. */
    public const GAP_MINUTES = 240;

    /**
     * The patrol, numbered from 1, that starts the second sitting, or null for one sitting. The
     * first sitting takes the larger half of an odd number of patrols.
     */
    public function secondStartsAt(int $patrolsPerDay): ?int
    {
        return $this === self::One ? null : intdiv($patrolsPerDay + 1, 2) + 1;
    }

    public function label(): string
    {
        return match ($this) {
            self::One => 'One sitting',
            self::Two => 'Two sittings',
        };
    }
}
