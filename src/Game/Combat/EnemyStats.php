<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

/**
 * One enemy role's numbers from config/balance.php. XP and supplies are what a win pays on
 * Patrol, before the risk's pay.
 */
final class EnemyStats
{
    public function __construct(
        public readonly int $health,
        public readonly int $attack,
        public readonly int $defense,
        public readonly int $xp,
        public readonly int $supplies,
    ) {
    }

    /**
     * These numbers at $fightPercent of their health and Attack, and $payPercent of their XP and
     * supplies: a holdout's (Holdouts) or a boss run's guard's (decision 66). Defense stays, as it
     * does when enemies grow. Each number is rounded to the nearest whole number, halves up, and
     * health is at least 1.
     */
    public function share(int $fightPercent, int $payPercent = 100): self
    {
        return new self(
            max(1, self::percentOf($this->health, $fightPercent)),
            self::percentOf($this->attack, $fightPercent),
            $this->defense,
            self::percentOf($this->xp, $payPercent),
            self::percentOf($this->supplies, $payPercent),
        );
    }

    /**
     * @return array{health: int, attack: int, defense: int, xp: int, supplies: int}
     */
    public function toArray(): array
    {
        return [
            'health' => $this->health,
            'attack' => $this->attack,
            'defense' => $this->defense,
            'xp' => $this->xp,
            'supplies' => $this->supplies,
        ];
    }

    private static function percentOf(int $amount, int $percent): int
    {
        return intdiv(2 * $amount * $percent + 100, 200);
    }
}
