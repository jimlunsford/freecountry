<?php

declare(strict_types=1);

namespace FreeCountry\Game\Patrol;

/**
 * The risk a player picks for a patrol. Quiet is safer and pays less: three quarters of the
 * supplies and a little over half the XP. Hunt is harder and pays double. config/balance.php holds
 * each risk's numbers under patrol.risks.
 */
enum Risk: string
{
    case Quiet = 'quiet';
    case Patrol = 'patrol';
    case Hunt = 'hunt';

    /**
     * The button label.
     */
    public function label(): string
    {
        return match ($this) {
            self::Quiet => 'Quiet',
            self::Patrol => 'Patrol',
            self::Hunt => 'Hunt',
        };
    }

    /**
     * What the risk means, in plain words, under the button.
     */
    public function note(): string
    {
        return match ($this) {
            self::Quiet => 'Safer. Pays less.',
            self::Patrol => 'Normal risk. Normal pay.',
            self::Hunt => 'Harder. Pays double.',
        };
    }

    /**
     * The patrol's name on its screens, like "Quiet patrol".
     */
    public function title(): string
    {
        return match ($this) {
            self::Quiet => 'Quiet patrol',
            self::Patrol => 'Patrol',
            self::Hunt => 'Hunt',
        };
    }
}
