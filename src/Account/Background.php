<?php

declare(strict_types=1);

namespace FreeCountry\Account;

/**
 * The seven backgrounds. A player picks one at sign-up, and it never changes.
 *
 * Each gives a small bonus, with its number in the backgrounds section of config/balance.php
 * (see FreeCountry\Game\BackgroundBonuses). Sign-up shows each one's card from the content, in
 * dialogue/backgrounds.json: who the player was, then the bonus in plain words.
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
}
