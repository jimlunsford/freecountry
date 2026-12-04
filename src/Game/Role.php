<?php

declare(strict_types=1);

namespace FreeCountry\Game;

/**
 * An enemy's role. Scouts show up mostly on Quiet patrols, heavies mostly on Hunt.
 */
enum Role: string
{
    case Scout = 'scout';
    case Rifleman = 'rifleman';
    case Specialist = 'specialist';
    case Heavy = 'heavy';

    /**
     * The role's name on the fight card.
     */
    public function label(): string
    {
        return match ($this) {
            self::Scout => 'Scout',
            self::Rifleman => 'Rifleman',
            self::Specialist => 'Specialist',
            self::Heavy => 'Heavy',
        };
    }
}
