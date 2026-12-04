<?php

declare(strict_types=1);

namespace FreeCountry\Game;

/**
 * Every random roll in the game comes from here: hits, damage, encounters, event results and
 * which line of the content shows. The game uses RandomDice. Tests and the simulators pass
 * seeded or scripted dice, so a run can be repeated exactly.
 */
abstract class Dice
{
    /**
     * A whole number from $min to $max, both included.
     */
    abstract public function roll(int $min, int $max): int;

    /**
     * True $chance times in 100. 0 is never, 100 is always.
     */
    final public function percent(int $chance): bool
    {
        return $this->roll(1, 100) <= $chance;
    }

    /**
     * One key, picked by weight: ['scout' => 3, 'heavy' => 1] picks "scout" three times in
     * four. A weight of 0 is never picked.
     *
     * @template K of array-key
     * @param array<K, int> $weights At least one weight above 0, none below.
     * @return K
     */
    final public function pick(array $weights): int|string
    {
        $total = 0;
        foreach ($weights as $weight) {
            if ($weight < 0) {
                throw new \InvalidArgumentException('A weight can\'t be below 0.');
            }
            $total += $weight;
        }
        if ($total === 0) {
            throw new \InvalidArgumentException('Nothing to pick: every weight is 0.');
        }

        $left = $this->roll(1, $total);
        foreach ($weights as $key => $weight) {
            $left -= $weight;
            if ($left <= 0) {
                return $key;
            }
        }

        throw new \LogicException('A roll landed outside the weights.');
    }

    /**
     * One item of a list, each as likely as the next.
     *
     * @template T
     * @param non-empty-list<T> $items
     * @return T
     */
    final public function one(array $items): mixed
    {
        return $items[$this->roll(0, count($items) - 1)];
    }
}
