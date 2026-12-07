<?php

declare(strict_types=1);

namespace FreeCountry\Net;

/**
 * A story moment config/net.php ties to the net: what earns a title (decision 72), and what makes
 * an event post.
 */
enum Moment: string
{
    /** A win that crosses a level mark. Only event posts use it. */
    case LevelUp = 'level-up';

    /** Winning a boss run, named by its id in config/story.php. */
    case Won = 'won';

    /** Freeing a town. Only titles use it. */
    case Freed = 'freed';
}
