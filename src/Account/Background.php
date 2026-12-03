<?php

declare(strict_types=1);

namespace FreeCountry\Account;

/**
 * The seven backgrounds. A player picks one at sign-up, and it never changes.
 *
 * Only the choice is stored now. The bonuses arrive in later phases, with their numbers
 * in the balance file.
 */
enum Background: string
{
    case Mechanic = 'mechanic';
    case Nurse = 'nurse';
    case Hunter = 'hunter';
    case Cop = 'cop';
    case Veteran = 'veteran';
    case Farmer = 'farmer';
    case Firefighter = 'firefighter';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * What the background is good for, in one line.
     */
    public function line(): string
    {
        return match ($this) {
            self::Mechanic => 'Better trades at the scavenger.',
            self::Nurse => 'Heals more at the aid station.',
            self::Hunter => 'Finds more supplies on patrol.',
            self::Cop => 'Spots ambushes more often on patrol.',
            self::Veteran => 'Hits a little harder in fights.',
            self::Farmer => 'A little more health.',
            self::Firefighter => 'Takes a little less damage.',
        };
    }
}
