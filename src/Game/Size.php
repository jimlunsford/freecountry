<?php

declare(strict_types=1);

namespace FreeCountry\Game;

/**
 * How big an event's gain or loss is. config/balance.php turns each size into a number.
 */
enum Size: string
{
    case Small = 'small';
    case Medium = 'medium';
}
