<?php

declare(strict_types=1);

namespace FreeCountry\Game;

use FreeCountry\Balance\Balance;
use FreeCountry\Support\SettingsException;

/**
 * Levels from XP, and what a level adds, from config/balance.php.
 *
 * A player's level is the highest one whose XP mark they have reached, up to player.max_level.
 * Past the top level XP keeps counting, so nothing is lost when a later chapter raises the cap.
 * Each level above 1 adds the same health, Attack and Defense.
 */
final class Levels
{
    /** The highest cap the level column (TINYINT UNSIGNED) holds. */
    private const MAX_CAP = 255;

    /**
     * @param array<int, int> $marks The XP to reach each level, keyed by level from 1 to the cap.
     *     Level 1 is 0, and each mark is above the one before.
     * @param Growth $step What each level above 1 adds.
     */
    public function __construct(
        private readonly array $marks,
        public readonly Growth $step,
        public readonly int $maxLevel,
    ) {
        $problems = [];
        if ($maxLevel < 1 || $maxLevel > self::MAX_CAP) {
            $problems[] = sprintf('player.max_level is %d. It must be 1 to %d.', $maxLevel, self::MAX_CAP);
        } elseif (array_keys($marks) !== range(1, $maxLevel)) {
            $problems[] = sprintf('levels.xp must give the XP for each level from 1 to %d, in order.', $maxLevel);
        } else {
            if ($marks[1] !== 0) {
                $problems[] = 'levels.xp.1 must be 0: every player starts at level 1.';
            }
            for ($level = 2; $level <= $maxLevel; $level++) {
                if ($marks[$level] <= $marks[$level - 1]) {
                    $problems[] = sprintf('levels.xp.%d must be above levels.xp.%d.', $level, $level - 1);
                }
            }
        }
        foreach (['health' => $step->health, 'attack' => $step->attack, 'defense' => $step->defense] as $stat => $value) {
            if ($value < 0 || $value > 1000) {
                $problems[] = sprintf('levels.%s is %d. It must be 0 to 1000.', $stat, $value);
            }
        }

        if ($problems !== []) {
            throw new SettingsException("The level numbers in the balance file don't work:\n" . implode("\n", $problems));
        }
    }

    public static function fromBalance(Balance $balance): self
    {
        $marks = [];
        foreach ($balance->array('levels.xp') as $level => $xp) {
            if (!is_int($level) || !is_int($xp)) {
                throw new SettingsException('levels.xp must map each level to a whole number of XP, like 2 => 100.');
            }
            $marks[$level] = $xp;
        }

        return new self(
            $marks,
            new Growth($balance->int('levels.health'), $balance->int('levels.attack'), $balance->int('levels.defense')),
            $balance->int('player.max_level'),
        );
    }

    /**
     * The level this much XP earns, from 1 up to the cap.
     */
    public function level(int $xp): int
    {
        $level = 1;
        foreach ($this->marks as $at => $mark) {
            if ($xp >= $mark) {
                $level = $at;
            }
        }

        return $level;
    }

    /**
     * The XP a player needs to reach this level.
     */
    public function mark(int $level): int
    {
        return $this->marks[$level] ?? throw new \InvalidArgumentException(sprintf('Level must be 1 to %d.', $this->maxLevel));
    }

    /**
     * The XP mark of the level after the one this XP earns, or null at the top level.
     */
    public function nextMark(int $xp): ?int
    {
        $level = $this->level($xp);

        return $level >= $this->maxLevel ? null : $this->marks[$level + 1];
    }

    /**
     * What the levels above 1 add, up to this one.
     */
    public function growth(int $level): Growth
    {
        return $this->step->times(max(0, min($level, $this->maxLevel) - 1));
    }
}
