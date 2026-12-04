<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Game\Patrol\Risk;

/**
 * Which risk a simulated player picks for each patrol of the day.
 *
 * The targets name two players: one who picks Patrol every time, and a hunter who picks Hunt for
 * most patrols. Ours hunts twelve times out of fifteen and takes a Patrol every fifth patrol.
 * The quiet player is there to compare with.
 */
enum PlayStyle: string
{
    case Quiet = 'quiet';
    case Patrol = 'patrol';
    case Hunter = 'hunter';

    /** The hunter takes a Patrol instead of a Hunt every this many patrols. */
    private const HUNTER_BREAK_EVERY = 5;

    /**
     * The risk for one patrol, numbered from 1.
     */
    public function risk(int $patrol): Risk
    {
        return match ($this) {
            self::Quiet => Risk::Quiet,
            self::Patrol => Risk::Patrol,
            self::Hunter => $patrol % self::HUNTER_BREAK_EVERY === 0 ? Risk::Patrol : Risk::Hunt,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Quiet => 'Quiet player',
            self::Patrol => 'Patrol player',
            self::Hunter => 'Hunter',
        };
    }

    /**
     * What the player picks, in plain words.
     */
    public function picks(): string
    {
        return match ($this) {
            self::Quiet => 'Quiet every time',
            self::Patrol => 'Patrol every time',
            self::Hunter => 'Hunt, with a Patrol every ' . self::HUNTER_BREAK_EVERY . 'th',
        };
    }
}
