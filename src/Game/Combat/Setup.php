<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

/**
 * What the player has set up for their next Attack (decision 46).
 *
 * Aim is the risky setup: the enemy's answer comes in full, and the shot gets Aim's big bonus.
 * Take cover is the safe one: it blocks most of the enemy's answer, and the shot gets a smaller
 * bonus. The two don't stack: a new setup replaces the old one. Attack spends a setup, and any
 * other move loses it. Fight it out's first Attack counts as an Attack.
 */
enum Setup: string
{
    case None = 'none';

    /** After Aim: the next Attack is an aimed shot. */
    case Aimed = 'aimed';

    /** After Take cover: the next Attack is a steady shot. */
    case Steady = 'steady';
}
