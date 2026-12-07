<?php

declare(strict_types=1);

namespace FreeCountry\Net;

/**
 * Why the net turned down a post, a reply or a reaction. Nothing changed, and a refused post or
 * reply doesn't count toward the limits. The value is the line's list in the content's
 * dialogue/radio-net.json, so the player reads the content's words.
 */
enum NetRefusal: string
{
    /** Posting and replying open with the first briefing (decision 74). */
    case BeforeBriefing = 'before_briefing';

    /** Nothing to send: the box was empty, or held only spaces. Shows the write box's line. */
    case Empty = 'write_box';

    /** Over the net's length (decision 73). */
    case TooLong = 'too_long';

    /** The slur filter caught it. */
    case Slur = 'slur';

    /** The link filter caught it (decision 79). */
    case Link = 'link';

    /** The day's posts and replies are used up until 0400 (decision 73). */
    case DayLimit = 'day_limit';

    /** Sooner than the wait after the last post or reply (decision 73). */
    case TooFast = 'too_fast';

    /** The post was deleted, so it takes no reply or reaction. */
    case Deleted = 'deleted';

    /**
     * The order the checks run in, after the gate: an empty box first, then the length, the slur
     * filter, the link filter and the two limits, the day's first.
     *
     * @return list<self>
     */
    public static function order(): array
    {
        return [self::BeforeBriefing, self::Empty, self::TooLong, self::Slur, self::Link, self::DayLimit, self::TooFast];
    }
}
