<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Role;
use FreeCountry\Support\SettingsException;

/**
 * The fight numbers from config/balance.php, and the two formulas built on them.
 *
 * Chance to hit, in percent:
 *   hit_percent + hit_per_point x (Attack - Defense) + any aim bonus,
 *   kept between min_hit_percent and max_hit_percent.
 *
 * Damage of a hit:
 *   Attack x a random swing of up to damage_spread_percent either way x any aim bonus
 *   x armor / (armor + Defense), rounded to the nearest whole number, and at least 1.
 *
 * Every number is checked when the rules load, so a typo in the balance file stops the game
 * loudly instead of breaking a fight.
 */
final class CombatRules
{
    /**
     * @param array<string, EnemyStats> $enemies Each role's numbers, keyed by role.
     */
    public function __construct(
        public readonly int $playerAttack,
        public readonly int $playerDefense,
        public readonly int $hitPercent,
        public readonly int $hitPerPoint,
        public readonly int $minHitPercent,
        public readonly int $maxHitPercent,
        public readonly int $damageSpreadPercent,
        public readonly int $armor,
        public readonly int $aimHitBonus,
        public readonly int $aimDamagePercent,
        public readonly int $coverDefense,
        public readonly int $bandageHeal,
        public readonly int $bandageCost,
        public readonly int $fallBackPercent,
        public readonly int $lowHealthPercent,
        private readonly array $enemies,
    ) {
        $problems = [];
        self::check($problems, 'player.attack', $playerAttack, 1, 1000);
        self::check($problems, 'player.defense', $playerDefense, 0, 1000);
        self::check($problems, 'combat.hit_percent', $hitPercent, 0, 100);
        self::check($problems, 'combat.hit_per_point', $hitPerPoint, 0, 100);
        self::check($problems, 'combat.min_hit_percent', $minHitPercent, 1, 100);
        self::check($problems, 'combat.max_hit_percent', $maxHitPercent, $minHitPercent, 100);
        self::check($problems, 'combat.damage_spread_percent', $damageSpreadPercent, 0, 99);
        self::check($problems, 'combat.armor', $armor, 1, 1000);
        self::check($problems, 'combat.aim_hit_bonus', $aimHitBonus, 0, 100);
        self::check($problems, 'combat.aim_damage_percent', $aimDamagePercent, 0, 1000);
        self::check($problems, 'combat.cover_defense', $coverDefense, 0, 1000);
        self::check($problems, 'combat.bandage_heal', $bandageHeal, 1, 1000);
        self::check($problems, 'combat.bandage_cost', $bandageCost, 0, 100000);
        self::check($problems, 'combat.fall_back_percent', $fallBackPercent, 0, 100);
        self::check($problems, 'combat.low_health_percent', $lowHealthPercent, 0, 99);

        foreach (Role::cases() as $role) {
            $stats = $enemies[$role->value] ?? null;
            if ($stats === null) {
                $problems[] = sprintf('enemies.%s is missing.', $role->value);
                continue;
            }
            $at = 'enemies.' . $role->value . '.';
            self::check($problems, $at . 'health', $stats->health, 1, 100000);
            self::check($problems, $at . 'attack', $stats->attack, 0, 1000);
            self::check($problems, $at . 'defense', $stats->defense, 0, 1000);
            self::check($problems, $at . 'xp', $stats->xp, 0, 100000);
            self::check($problems, $at . 'supplies', $stats->supplies, 0, 100000);
        }

        if ($problems !== []) {
            throw new SettingsException("The fight numbers in the balance file don't work:\n" . implode("\n", $problems));
        }
    }

    public static function fromBalance(Balance $balance): self
    {
        $enemies = [];
        foreach (Role::cases() as $role) {
            $at = 'enemies.' . $role->value . '.';
            $enemies[$role->value] = new EnemyStats(
                $balance->int($at . 'health'),
                $balance->int($at . 'attack'),
                $balance->int($at . 'defense'),
                $balance->int($at . 'xp'),
                $balance->int($at . 'supplies'),
            );
        }

        return new self(
            $balance->int('player.attack'),
            $balance->int('player.defense'),
            $balance->int('combat.hit_percent'),
            $balance->int('combat.hit_per_point'),
            $balance->int('combat.min_hit_percent'),
            $balance->int('combat.max_hit_percent'),
            $balance->int('combat.damage_spread_percent'),
            $balance->int('combat.armor'),
            $balance->int('combat.aim_hit_bonus'),
            $balance->int('combat.aim_damage_percent'),
            $balance->int('combat.cover_defense'),
            $balance->int('combat.bandage_heal'),
            $balance->int('combat.bandage_cost'),
            $balance->int('combat.fall_back_percent'),
            $balance->int('combat.low_health_percent'),
            $enemies,
        );
    }

    public function enemy(Role $role): EnemyStats
    {
        return $this->enemies[$role->value] ?? throw new \LogicException(sprintf('No numbers for role %s.', $role->value));
    }

    /**
     * The player's side of a fight, with the base Attack and Defense.
     */
    public function fighter(int $health, int $maxHealth, int $supplies): Fighter
    {
        return new Fighter($health, $maxHealth, $supplies, $this->playerAttack, $this->playerDefense);
    }

    /**
     * The chance to hit, in percent.
     */
    public function hitChance(int $attack, int $defense, int $bonus = 0): int
    {
        $chance = $this->hitPercent + $this->hitPerPoint * ($attack - $defense) + $bonus;

        return max($this->minHitPercent, min($this->maxHitPercent, $chance));
    }

    /**
     * The damage of a hit.
     *
     * @param int $swing The random swing, in percent: 100 is the hit's full weight. See swingRange().
     * @param int $bonusPercent Extra damage in percent, like an aimed shot's.
     */
    public function damage(int $attack, int $defense, int $swing, int $bonusPercent = 0): int
    {
        $top = $attack * $swing * (100 + $bonusPercent) * $this->armor;
        $bottom = 100 * 100 * ($this->armor + max(0, $defense));

        // Rounded to the nearest whole number, halves up, in whole-number math.
        return max(1, intdiv(2 * $top + $bottom, 2 * $bottom));
    }

    /**
     * The lowest and highest swing a hit can roll, in percent.
     *
     * @return array{int, int}
     */
    public function swingRange(): array
    {
        return [100 - $this->damageSpreadPercent, 100 + $this->damageSpreadPercent];
    }

    /**
     * Health under this shows the low-health line.
     */
    public function lowHealth(int $maxHealth): int
    {
        return intdiv($maxHealth * $this->lowHealthPercent + 99, 100);
    }

    /**
     * @param list<string> $problems
     */
    private static function check(array &$problems, string $key, int $value, int $min, int $max): void
    {
        if ($value < $min || $value > $max) {
            $problems[] = sprintf('%s is %d. It must be %d to %d.', $key, $value, $min, $max);
        }
    }
}
