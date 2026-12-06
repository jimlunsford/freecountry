<?php

declare(strict_types=1);

namespace FreeCountry\Game\Board;

/**
 * What a job on the safehouse board counts, for the game day. config/story.php gives each job its
 * kind, and its header says what each counts.
 */
enum JobKind: string
{
    /** Wins: over a role, over some sides, or in fights without a move. */
    case Wins = 'wins';

    /** Hits landed with a setup: an aimed shot or a steady one. */
    case Hits = 'hits';

    /** Patrols that end as an event, not a fight. Story events count. */
    case Events = 'events';

    /** Supplies stashed. Supplies taken out count against it. */
    case Stash = 'stash';

    /**
     * The keys a job of this kind may have in config/story.php, beside "kind".
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return match ($this) {
            self::Wins => ['role', 'sides', 'without'],
            self::Hits => ['setup'],
            self::Events, self::Stash => [],
        };
    }
}
