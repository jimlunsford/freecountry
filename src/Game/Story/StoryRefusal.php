<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

/**
 * Why the game turned down a story action: a step of invasion night, a move in its guided fight or
 * opening a briefing. Nothing changed. The screens say it in plain words.
 */
enum StoryRefusal: string
{
    /** The form was for a step of invasion night that is already behind the player. */
    case NightStale = 'night-stale';

    /** Invasion night is done. It plays once. */
    case NightDone = 'night-done';

    /** The guided fight isn't over yet: its last move comes first. */
    case FightNotOver = 'fight-not-over';

    /** The guided fight asks for another move. */
    case NotThatMove = 'not-that-move';

    /** Invasion night comes first. */
    case NightFirst = 'night-first';

    /** The form was for a briefing that isn't due: already opened, or not yet. */
    case BriefingStale = 'briefing-stale';

    /** A fight on patrol is open. */
    case FightOpen = 'fight-open';

    /** An event on patrol waits for a choice. */
    case EventOpen = 'event-open';

    /** A boss run is on. It ends only in a win or a loss. */
    case RunOpen = 'run-open';

    /**
     * What the player reads.
     */
    public function message(): string
    {
        return match ($this) {
            self::NightStale => 'That was already done. Here is where the night stands.',
            self::NightDone => 'Invasion night is behind you.',
            self::FightNotOver => 'Finish the fight first.',
            self::NotThatMove => 'Not yet. Play the move he asks for.',
            self::NightFirst => 'Invasion night comes first.',
            self::BriefingStale => 'That briefing isn\'t waiting for you. Here is where things stand.',
            self::FightOpen => 'Finish your fight first.',
            self::EventOpen => 'Make your choice on patrol first.',
            self::RunOpen => 'Your boss run is still on. It ends in a win or a loss.',
        };
    }
}
