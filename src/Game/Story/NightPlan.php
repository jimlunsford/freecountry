<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

use FreeCountry\Game\Combat\Move;

/**
 * Invasion night, as config/story.php gives it: the story file of its scene cards, the card the
 * guided fight comes after, the enemy it is against, the dialogue file of its lines, and its steps.
 * Each step is named by its line list and asks for one move, in order, one a round.
 */
final class NightPlan
{
    /** The guided fight's first line, before any step. */
    public const CONTACT = 'contact';

    /** The guided fight's last line, when the enemy goes down. */
    public const WIN = 'win';

    /**
     * @param int $fightAfter The guided fight comes after this many cards.
     * @param non-empty-array<string, Move> $steps Each step's line list, with the move it asks for.
     */
    public function __construct(
        public readonly string $cards,
        public readonly int $fightAfter,
        public readonly string $enemy,
        public readonly string $lines,
        public readonly array $steps,
    ) {
    }

    /**
     * The move the step asks for, counting from 0, or null past the last step.
     */
    public function move(int $step): ?Move
    {
        return array_values($this->steps)[$step] ?? null;
    }

    /**
     * The line list for the step, counting from 0, or null past the last step.
     */
    public function line(int $step): ?string
    {
        return array_keys($this->steps)[$step] ?? null;
    }

    /**
     * Every line list in the dialogue file, in the order the fight shows them.
     *
     * @return non-empty-list<string>
     */
    public function lineLists(): array
    {
        return [self::CONTACT, ...array_keys($this->steps), self::WIN];
    }
}
