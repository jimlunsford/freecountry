<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

/**
 * What the player does in a round. The enemy answers every move except one that ends the fight.
 */
enum Move: string
{
    /** A normal shot: a hit or a miss. */
    case Attack = 'attack';

    /** No shot this round. The next Attack hits harder, if it comes next. */
    case Aim = 'aim';

    /** Defense goes up against the enemy's answer this round. */
    case TakeCover = 'take-cover';

    /** Spend carried supplies to heal. */
    case Bandage = 'bandage';

    /** Try to get away. A failure gives the enemy a hit that can't miss. */
    case FallBack = 'fall-back';

    /** Attack every round until the fight ends. */
    case FightItOut = 'fight-it-out';

    public function label(): string
    {
        return match ($this) {
            self::Attack => 'Attack',
            self::Aim => 'Aim',
            self::TakeCover => 'Take cover',
            self::Bandage => 'Bandage',
            self::FallBack => 'Fall back',
            self::FightItOut => 'Fight it out',
        };
    }
}
