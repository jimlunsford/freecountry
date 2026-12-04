<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Support;

use FreeCountry\Game\Dice;

/**
 * Dice that roll the numbers a test lists, in order. A roll outside the asked range, or one
 * more than the script holds, fails the test, so a script that no longer matches the rules is
 * caught instead of quietly playing out differently.
 */
final class ScriptedDice extends Dice
{
    /** @var list<int> */
    private array $script;

    /** @var list<array{int, int}> The range of every roll so far. */
    public array $asked = [];

    public function __construct(int ...$script)
    {
        $this->script = array_values($script);
    }

    /**
     * Add more rolls to the end of the script.
     */
    public function then(int ...$rolls): self
    {
        array_push($this->script, ...$rolls);

        return $this;
    }

    public function roll(int $min, int $max): int
    {
        $this->asked[] = [$min, $max];
        if ($this->script === []) {
            throw new \LogicException(sprintf('The script ran out at a roll of %d to %d.', $min, $max));
        }

        $value = array_shift($this->script);
        if ($value < $min || $value > $max) {
            throw new \LogicException(sprintf('The script rolled %d for a roll of %d to %d.', $value, $min, $max));
        }

        return $value;
    }

    /**
     * Rolls the script still holds.
     */
    public function left(): int
    {
        return count($this->script);
    }
}
