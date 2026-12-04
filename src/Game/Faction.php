<?php

declare(strict_types=1);

namespace FreeCountry\Game;

/**
 * The side an enemy fights for. Russia and El Corredor hold most of Columbus. The other four are
 * in config/enemies.php now and join patrols when Phase 3, prompt 2 sets the faction mix.
 */
enum Faction: string
{
    case Russia = 'russia';
    case ElCorredor = 'el-corredor';
    case China = 'china';
    case NorthKorea = 'north-korea';
    case IranCells = 'iran-cells';
    case LaLlave = 'la-llave';
}
