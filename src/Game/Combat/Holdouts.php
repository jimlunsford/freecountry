<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

use FreeCountry\Balance\Balance;
use FreeCountry\Support\SettingsException;

/**
 * Holdouts after City Hall (decisions 56 and 63): a freed player's patrol fights meet the same
 * enemies, grown to their level as always, at fight_percent of their health and Attack, and a win
 * pays pay_percent of the enemy's XP and supplies at the patrol's risk. Defense stays, as it does
 * when enemies grow. From the holdouts section of config/balance.php. Each number is rounded to the
 * nearest whole number, halves up, and health is at least 1.
 */
final class Holdouts
{
    public function __construct(
        public readonly int $fightPercent,
        public readonly int $payPercent,
    ) {
        $problems = [];
        if ($fightPercent < 1 || $fightPercent > 100) {
            $problems[] = sprintf('holdouts.fight_percent is %d. It must be 1 to 100.', $fightPercent);
        }
        if ($payPercent < 0 || $payPercent > 100) {
            $problems[] = sprintf('holdouts.pay_percent is %d. It must be 0 to 100.', $payPercent);
        }
        if ($problems !== []) {
            throw new SettingsException("The holdouts' numbers in the balance file don't work:\n" . implode("\n", $problems));
        }
    }

    public static function fromBalance(Balance $balance): self
    {
        return new self($balance->int('holdouts.fight_percent'), $balance->int('holdouts.pay_percent'));
    }

    /**
     * An enemy's numbers as a holdout.
     */
    public function weaken(EnemyStats $stats): EnemyStats
    {
        return new EnemyStats(
            max(1, self::percentOf($stats->health, $this->fightPercent)),
            self::percentOf($stats->attack, $this->fightPercent),
            $stats->defense,
            self::percentOf($stats->xp, $this->payPercent),
            self::percentOf($stats->supplies, $this->payPercent),
        );
    }

    private static function percentOf(int $amount, int $percent): int
    {
        return intdiv(2 * $amount * $percent + 100, 200);
    }
}
