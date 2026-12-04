<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

/**
 * Where a fight stands. Only an open fight takes moves.
 */
enum FightStatus: string
{
    case Open = 'open';
    case Won = 'won';
    case Lost = 'lost';
    case FellBack = 'fell-back';
}
