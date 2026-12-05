<?php

declare(strict_types=1);

namespace FreeCountry\Game;

/**
 * The side an enemy fights for. Russia and El Corredor hold most of Columbus: two thirds of fights.
 * The other four share the last third (patrol.factions in config/balance.php). A beaten enemy's
 * drop comes from its side.
 */
enum Faction: string
{
    case Russia = 'russia';
    case ElCorredor = 'el-corredor';
    case China = 'china';
    case NorthKorea = 'north-korea';
    case IranCells = 'iran-cells';
    case LaLlave = 'la-llave';

    /**
     * The side's name, like "El Corredor".
     */
    public function label(): string
    {
        return match ($this) {
            self::Russia => 'Russia',
            self::ElCorredor => 'El Corredor',
            self::China => 'China',
            self::NorthKorea => 'North Korea',
            self::IranCells => "Iran's cells",
            self::LaLlave => 'La Llave',
        };
    }
}
