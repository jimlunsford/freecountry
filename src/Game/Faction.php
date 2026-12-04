<?php

declare(strict_types=1);

namespace FreeCountry\Game;

/**
 * The side an enemy fights for.
 */
enum Faction: string
{
    case Russia = 'russia';
    case ElCorredor = 'el-corredor';
}
