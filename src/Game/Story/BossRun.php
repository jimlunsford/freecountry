<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

use FreeCountry\Game\Combat\SignatureMove;

/**
 * A boss run, as config/story.php records it: two guards by enemy id, then the boss, where the
 * three fights come among the run's cards, the boss's signature move and the boss gear a win gives.
 *
 * A run is a row of steps: its cards in order, one a screen, with each fight right after the card
 * it follows. The boss fight follows the last card, so the run's cards number as many as the last
 * fight's place, and bin/content-check checks that story/<run>.json holds exactly that many. A
 * player's run stores the step it stands on, counted from 0.
 */
final class BossRun
{
    /** A run's win cards are in story/<run>-won.json. */
    public const WON = '-won';

    /** The run meets two guards, then its boss (decision 49). */
    public const FIGHTS = 3;

    /** @var list<array{card: int|null, fight: int|null}> Each step: a card's number, from 1, or a fight's, from 0. */
    private readonly array $steps;

    /**
     * @param list<string> $guards Enemy ids, in the order the run meets them.
     * @param list<int> $fightsAfter For each fight, in order, the number of the card it follows.
     *     Rising or level, from 1. The last is the boss fight's, after the last card.
     */
    public function __construct(
        public readonly string $id,
        public readonly array $guards,
        public readonly string $boss,
        public readonly array $fightsAfter,
        public readonly SignatureMove $signature,
        public readonly string $gear,
    ) {
        if (count($guards) !== self::FIGHTS - 1 || count($fightsAfter) !== self::FIGHTS) {
            throw new \InvalidArgumentException(sprintf('Run %s needs %d guards and a place for each of its %d fights.', $id, self::FIGHTS - 1, self::FIGHTS));
        }
        $steps = [];
        $cards = $fightsAfter[self::FIGHTS - 1];
        for ($card = 1; $card <= $cards; $card++) {
            $steps[] = ['card' => $card, 'fight' => null];
            foreach ($fightsAfter as $fight => $after) {
                if ($after === $card) {
                    $steps[] = ['card' => null, 'fight' => $fight];
                }
            }
        }
        if (count($steps) !== $cards + self::FIGHTS) {
            throw new \InvalidArgumentException(sprintf('Run %s: each fight must follow one of its cards, in order.', $id));
        }
        $this->steps = $steps;
    }

    /**
     * The story file of the run's win cards.
     */
    public function wonCards(): string
    {
        return $this->id . self::WON;
    }

    /**
     * How many cards the run shows: the boss fight follows the last.
     */
    public function cards(): int
    {
        return $this->fightsAfter[self::FIGHTS - 1];
    }

    /**
     * How many steps the run has: its cards and its three fights.
     */
    public function steps(): int
    {
        return count($this->steps);
    }

    /**
     * The card a step shows, numbered from 1, or null when the step is a fight or past the end.
     */
    public function cardAt(int $step): ?int
    {
        return $this->steps[$step]['card'] ?? null;
    }

    /**
     * The fight a step is, numbered from 0 (the guards, then the boss), or null when the step is a
     * card or past the end.
     */
    public function fightAt(int $step): ?int
    {
        return $this->steps[$step]['fight'] ?? null;
    }

    /**
     * The enemy of a fight, numbered from 0: a guard's enemy id, or the boss's.
     */
    public function enemyOf(int $fight): string
    {
        return $this->guards[$fight] ?? $this->boss;
    }

    /**
     * True for the boss fight's number.
     */
    public function isBoss(int $fight): bool
    {
        return $fight === self::FIGHTS - 1;
    }

    /**
     * The step of a fight, numbered from 0.
     */
    public function fightStep(int $fight): int
    {
        foreach ($this->steps as $step => $at) {
            if ($at['fight'] === $fight) {
                return $step;
            }
        }

        throw new \InvalidArgumentException(sprintf('Run %s has no fight %d.', $this->id, $fight));
    }

    /**
     * The step of a card, numbered from 1.
     */
    public function cardStep(int $card): int
    {
        foreach ($this->steps as $step => $at) {
            if ($at['card'] === $card) {
                return $step;
            }
        }

        throw new \InvalidArgumentException(sprintf('Run %s has no card %d.', $this->id, $card));
    }
}
