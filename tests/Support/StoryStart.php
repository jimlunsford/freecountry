<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Support;

/**
 * Where a test player's story stands when AccountTestCase::makePlayer() makes them.
 */
enum StoryStart
{
    /** No story yet: invasion night comes first, as for every new player. */
    case None;

    /** Invasion night is done and nothing is found yet: set 1 is open. */
    case Night;

    /**
     * The whole story path up to City Hall is behind them: every briefing had, every set found and
     * Bakalar beaten. No story event turns up and no briefing waits, and Columbus isn't free yet, so
     * patrols meet the enemy at full strength and a test of anything else plays as before.
     */
    case Done;
}
