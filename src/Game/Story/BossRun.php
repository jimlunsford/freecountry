<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

/**
 * A boss run, as config/story.php records it for Phase 4, prompt 3: two guards by enemy id, then
 * the boss, its signature move and the boss gear a win gives. A stand-in until prompt 3 builds
 * the runs: today it only names the files and lists the content must hold.
 */
final class BossRun
{
    /** A run's win cards are in story/<run>-won.json. */
    public const WON = '-won';

    /**
     * @param list<string> $guards Enemy ids, in the order the run meets them.
     */
    public function __construct(
        public readonly string $id,
        public readonly array $guards,
        public readonly string $boss,
        public readonly string $signature,
        public readonly string $gear,
    ) {
    }

    /**
     * The story file of the run's win cards.
     */
    public function wonCards(): string
    {
        return $this->id . self::WON;
    }
}
