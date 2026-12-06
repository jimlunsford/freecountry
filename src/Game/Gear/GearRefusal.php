<?php

declare(strict_types=1);

namespace FreeCountry\Game\Gear;

/**
 * Why the game turned down a gear action: wearing, leaving, or dealing with a drop. Nothing
 * changed. The screens say it in plain words.
 */
enum GearRefusal: string
{
    /** A fight is open. Gear waits until it is over. */
    case FightOpen = 'fight-open';

    /** An event on patrol waits for a choice. */
    case EventOpen = 'event-open';

    /** A boss run is on. It ends only in a win or a loss. */
    case RunOpen = 'run-open';

    /** Boss gear can't be left behind (decision 64). */
    case BossGear = 'boss-gear';

    /** The form was for other gear than the player has now: worn, packed or left in another tab. */
    case GearStale = 'gear-stale';

    /** The form was for a drop that isn't waiting anymore. */
    case DropStale = 'drop-stale';

    /** The pack has no room for one more item. */
    case PackFull = 'pack-full';

    /** The item needs a higher level than the player has. */
    case AboveLevel = 'above-level';

    /**
     * What the player reads.
     *
     * @param int $packSize How many items the pack holds.
     */
    public function message(int $packSize): string
    {
        return match ($this) {
            self::FightOpen => 'Finish your fight first.',
            self::EventOpen => 'Make your choice on patrol first.',
            self::RunOpen => 'Your boss run is still on. It ends in a win or a loss.',
            self::BossGear => 'Boss gear stays with you. It can\'t be left behind.',
            self::GearStale => 'That page was out of date: your gear had changed. Nothing moved. Here is where it stands.',
            self::DropStale => 'That page was out of date: the drop was already taken care of. Here is where things stand.',
            self::PackFull => sprintf('Your pack is full: %1$d of %1$d. Leave something to make room.', $packSize),
            self::AboveLevel => 'Your level is too low to wear that.',
        };
    }

    /**
     * A short reason, for under a button that can't be used.
     */
    public function note(): string
    {
        return match ($this) {
            self::FightOpen => 'Fight in progress',
            self::EventOpen => 'Choice waiting',
            self::RunOpen => 'Run in progress',
            self::BossGear => 'Boss gear stays',
            self::PackFull => 'Pack is full',
            self::AboveLevel => 'Level too low',
            default => 'Not now',
        };
    }

    /**
     * True for a form that was out of date. The screen shows where things stand now.
     */
    public function isStale(): bool
    {
        return $this === self::GearStale || $this === self::DropStale;
    }
}
