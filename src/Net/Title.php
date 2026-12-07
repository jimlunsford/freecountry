<?php

declare(strict_types=1);

namespace FreeCountry\Net;

/**
 * A title a player earns (decision 72), as config/net.php records it: its town, and the moment that
 * earns it, winning a run or freeing the town. Its name and card line are in the content's
 * dialogue/titles.json. Phase 5, prompt 2 builds earning and showing them.
 */
final class Title
{
    public function __construct(
        public readonly string $id,
        public readonly string $town,
        public readonly Moment $when,
        public readonly ?string $run,
    ) {
    }
}
