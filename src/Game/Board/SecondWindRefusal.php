<?php

declare(strict_types=1);

namespace FreeCountry\Game\Board;

/**
 * Why the game turned down a second wind. Nothing changed. "Already used today" has its line in the
 * second wind's dialogue file. The others are said in plain words.
 */
enum SecondWindRefusal: string
{
    /** Only while out until 0400 after a loss. */
    case NotOut = 'not-out';

    /** One a game day. The screens show the "already_used" line. */
    case UsedToday = 'used-today';

    case NoneHeld = 'none-held';

    /** The form was for another day, or for another number of second winds held. */
    case Stale = 'stale';

    /**
     * What the player reads, for each refusal but UsedToday, whose words are content.
     */
    public function message(): string
    {
        return match ($this) {
            self::NotOut => 'A second wind is only for after a lost fight, while you are out until the new day.',
            self::UsedToday => 'You used a second wind today already.',
            self::NoneHeld => 'You hold no second wind.',
            self::Stale => 'That page was out of date. Nothing was used. Here is where you stand.',
        };
    }
}
