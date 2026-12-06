<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Game\Combat\SignatureMove;

/**
 * How the run simulator's player plays a boss run. Careful is the player the targets use. The
 * others show what the careful player's answers to the signature moves are worth.
 */
enum RunPlay: string
{
    /**
     * The careful player: the fight plan and the bandage rule, as on patrol, and Take cover on a
     * warned round. They bandage at the usual line while the guard fires, because bandaging earlier
     * doesn't win more runs (docs/decisions.md, Phase 4, prompt 3).
     */
    case Careful = 'careful';

    /** The careful player, but they ignore the warning: no cover for the strike, unless the plan picks it. */
    case IgnoresWarnings = 'ignores-warnings';

    /**
     * The careful player, but they bandage earlier while the guard fires: under the low-health line
     * plus what the guard's shots still to come will take.
     */
    case EarlyBandage = 'early-bandage';

    /**
     * True when this way of playing differs from the careful player's against a boss with this
     * signature move: ignoring the warnings only against the warned strike, bandaging earlier only
     * against the extra guard.
     */
    public function meets(SignatureMove $move): bool
    {
        return match ($this) {
            self::Careful => true,
            self::IgnoresWarnings => $move === SignatureMove::WarnedStrike,
            self::EarlyBandage => $move === SignatureMove::ExtraGuard,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Careful => 'Careful',
            self::IgnoresWarnings => 'Ignores the warnings',
            self::EarlyBandage => 'Bandages earlier while the guard fires',
        };
    }
}
