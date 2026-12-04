<?php

declare(strict_types=1);

namespace FreeCountry\Game;

/**
 * The dice the game rolls. Without a seed they use the system's secure random source, so no
 * one can predict a roll. With a seed they repeat the same rolls every run, for the simulators.
 */
final class RandomDice extends Dice
{
    public function __construct(private readonly \Random\Randomizer $randomizer = new \Random\Randomizer())
    {
    }

    /**
     * Dice that roll the same numbers every time for the same seed.
     */
    public static function seeded(int $seed): self
    {
        return new self(new \Random\Randomizer(new \Random\Engine\Xoshiro256StarStar($seed)));
    }

    public function roll(int $min, int $max): int
    {
        return $this->randomizer->getInt($min, $max);
    }
}
