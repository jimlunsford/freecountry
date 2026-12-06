<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

/**
 * What a boss run waits on before it can start (StoryRules::runWaits()). The town's button says it.
 */
enum RunWait: string
{
    /** Bakalar opens with the last briefing (decision 47). */
    case Briefing = 'briefing';

    /** City Hall needs its level, story.city_hall_level. */
    case Level = 'level';

    /** City Hall needs Bakalar beaten. */
    case Bakalar = 'bakalar';

    /** City Hall waits for the last set of story events, the way a briefing waits for its set. */
    case Set = 'set';
}
