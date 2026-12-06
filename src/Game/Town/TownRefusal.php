<?php

declare(strict_types=1);

namespace FreeCountry\Game\Town;

use FreeCountry\Game\PlayerStates;

/**
 * Why the game turned down a heal at the aid station or a move to or from the stash. Nothing
 * changed. The screens say it in plain words.
 */
enum TownRefusal: string
{
    /** A fight is open. Town waits until it is over. */
    case FightOpen = 'fight-open';

    /** An event on patrol waits for a choice. */
    case EventOpen = 'event-open';

    /** A boss run is on. It ends only in a win or a loss. */
    case RunOpen = 'run-open';

    /** Lost a fight: no healing until the next daily reset. */
    case OutUntilReset = 'out-until-reset';

    case FullHealth = 'full-health';

    /** The supplies, carried and stashed together, don't reach one point of health. */
    case NotEnoughSupplies = 'not-enough-supplies';

    /** The heal's form was for other supplies, or the heal now costs more than it showed. */
    case HealStale = 'heal-stale';

    /** The stash form was for other supplies than the player has now. */
    case StashStale = 'stash-stale';

    case NothingToStash = 'nothing-to-stash';

    case NothingStashed = 'nothing-stashed';

    /** The amount wasn't a whole number of 1 or more. */
    case NotAnAmount = 'not-an-amount';

    case MoreThanCarried = 'more-than-carried';

    case MoreThanStashed = 'more-than-stashed';

    /** The move would put more supplies in one place than the game can store. */
    case TooMuch = 'too-much';

    /**
     * What the player reads.
     *
     * @param string $reset The next daily reset, like "0400 EST".
     */
    public function message(string $reset): string
    {
        return match ($this) {
            self::FightOpen => 'Finish your fight first.',
            self::EventOpen => 'Make your choice on patrol first.',
            self::RunOpen => 'Your boss run is still on. It ends in a win or a loss.',
            self::OutUntilReset => sprintf('Out until %s. No healing until the new day.', $reset),
            self::FullHealth => 'Your health is already full.',
            self::NotEnoughSupplies => 'Not enough supplies to heal.',
            self::HealStale => 'That page was out of date: your supplies or health had changed. Nothing was charged. Here is the price now.',
            self::StashStale => 'That page was out of date: your supplies had changed. Nothing moved. Here is where they stand.',
            self::NothingToStash => 'You carry no supplies to stash.',
            self::NothingStashed => 'Your stash is empty.',
            self::NotAnAmount => 'Enter a whole number of supplies, 1 or more.',
            self::MoreThanCarried => 'That is more than you carry.',
            self::MoreThanStashed => 'That is more than your stash holds.',
            self::TooMuch => sprintf('That would put more than %s supplies in one place.', number_format(PlayerStates::MAX_SUPPLIES)),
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
            self::OutUntilReset => 'Out until the new day',
            self::FullHealth => 'Health is full',
            self::NotEnoughSupplies => 'Not enough supplies',
            self::NothingToStash => 'Nothing carried',
            self::NothingStashed => 'Stash is empty',
            default => 'Not now',
        };
    }

    /**
     * True for a form that was out of date. The screen shows where things stand now.
     */
    public function isStale(): bool
    {
        return $this === self::HealStale || $this === self::StashStale;
    }
}
