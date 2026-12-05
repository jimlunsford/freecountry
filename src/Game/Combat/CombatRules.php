<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Role;
use FreeCountry\Support\SettingsException;

/**
 * The fight numbers from config/balance.php, and the two formulas built on them. The player's
 * Attack and Defense come with the fighter: PlayerRules works them out.
 *
 * Chance to hit, in percent:
 *   hit_percent + hit_per_point x (Attack - Defense) + any setup's bonus,
 *   kept between min_hit_percent and max_hit_percent.
 *
 * Damage of a hit:
 *   Attack x a random swing of up to damage_spread_percent either way x any bonus
 *   x armor / (armor + Defense), rounded to the nearest whole number, and at least 1.
 *   The player's bonus is an aimed or steady shot's plus the veteran's. A hit on a firefighter
 *   has their bonus taken off.
 *
 * The setups (decision 46): Aim gives the next Attack aim_hit_bonus to hit and aim_damage_percent
 * more damage, and a scope adds to the damage. Take cover adds cover_defense to the player's
 * Defense against the enemy's answer that round, and gives the next Attack steady_hit_bonus to hit
 * and steady_damage_percent more damage. Each of cover's bonuses is smaller than Aim's: Aim is the
 * risky setup, cover the safe one.
 *
 * Enemies grow with the player's level by one table, enemy_growth: against a player of each level
 * from 2 up, every enemy has that level's percent of its level 1 health and Attack, rounded to the
 * nearest whole number, halves up. Defense, XP and supplies stay the same.
 *
 * Every number is checked when the rules load, so a typo in the balance file stops the game
 * loudly instead of breaking a fight.
 */
final class CombatRules
{
    /** The most an enemy grows: ten times its level 1 numbers. */
    private const MAX_GROWTH_PERCENT = 1000;

    /**
     * @param array<string, EnemyStats> $enemies Each role's numbers against a level 1 player, keyed by role.
     * @param array<int, EnemyGrowth> $growth Enemy growth against a player of each level from 2
     *     up, keyed by level, in order and with no gaps. Above the last level, the last one holds.
     */
    public function __construct(
        public readonly int $hitPercent,
        public readonly int $hitPerPoint,
        public readonly int $minHitPercent,
        public readonly int $maxHitPercent,
        public readonly int $damageSpreadPercent,
        public readonly int $armor,
        public readonly int $aimHitBonus,
        public readonly int $aimDamagePercent,
        public readonly int $coverDefense,
        public readonly int $steadyHitBonus,
        public readonly int $steadyDamagePercent,
        public readonly int $bandageHealPercent,
        public readonly int $bandageCost,
        public readonly int $fallBackPercent,
        public readonly int $lowHealthPercent,
        private readonly array $enemies,
        private readonly array $growth = [],
    ) {
        $problems = [];
        self::check($problems, 'combat.hit_percent', $hitPercent, 0, 100);
        self::check($problems, 'combat.hit_per_point', $hitPerPoint, 0, 100);
        self::check($problems, 'combat.min_hit_percent', $minHitPercent, 1, 100);
        self::check($problems, 'combat.max_hit_percent', $maxHitPercent, $minHitPercent, 100);
        self::check($problems, 'combat.damage_spread_percent', $damageSpreadPercent, 0, 99);
        self::check($problems, 'combat.armor', $armor, 1, 1000);
        self::check($problems, 'combat.aim_hit_bonus', $aimHitBonus, 0, 100);
        self::check($problems, 'combat.aim_damage_percent', $aimDamagePercent, 0, 1000);
        self::check($problems, 'combat.cover_defense', $coverDefense, 0, 1000);
        self::check($problems, 'combat.steady_hit_bonus', $steadyHitBonus, 0, 100);
        self::check($problems, 'combat.steady_damage_percent', $steadyDamagePercent, 0, 1000);
        // Cover is the safe setup and Aim the risky one, so cover's bonuses are the smaller.
        self::smaller($problems, 'combat.steady_hit_bonus', $steadyHitBonus, 'combat.aim_hit_bonus', $aimHitBonus);
        self::smaller($problems, 'combat.steady_damage_percent', $steadyDamagePercent, 'combat.aim_damage_percent', $aimDamagePercent);
        self::check($problems, 'combat.bandage_heal_percent', $bandageHealPercent, 1, 100);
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

        if ($growth !== [] && array_keys($growth) !== range(2, count($growth) + 1)) {
            $problems[] = 'enemy_growth must give each level from 2 up, in order, with no gaps.';
        }
        $before = new EnemyGrowth();
        foreach ($growth as $level => $percent) {
            // Enemies never get weaker as the player climbs.
            self::check($problems, 'enemy_growth.' . $level . '.health', $percent->healthPercent, $before->healthPercent, self::MAX_GROWTH_PERCENT);
            self::check($problems, 'enemy_growth.' . $level . '.attack', $percent->attackPercent, $before->attackPercent, self::MAX_GROWTH_PERCENT);
            $before = $percent;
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

        // The table runs from level 2 to the top level, so every level a player can reach has its row.
        $maxLevel = $balance->int('player.max_level');
        $levels = $maxLevel > 1 ? range(2, $maxLevel) : [];
        if (array_keys($balance->array('enemy_growth')) !== $levels) {
            throw new SettingsException(sprintf(
                "The fight numbers in the balance file don't work:\nenemy_growth must give each level from 2 to player.max_level (%d), in order.",
                $maxLevel,
            ));
        }
        $growth = [];
        foreach ($levels as $level) {
            $growth[$level] = new EnemyGrowth(
                $balance->int('enemy_growth.' . $level . '.health'),
                $balance->int('enemy_growth.' . $level . '.attack'),
            );
        }

        return new self(
            $balance->int('combat.hit_percent'),
            $balance->int('combat.hit_per_point'),
            $balance->int('combat.min_hit_percent'),
            $balance->int('combat.max_hit_percent'),
            $balance->int('combat.damage_spread_percent'),
            $balance->int('combat.armor'),
            $balance->int('combat.aim_hit_bonus'),
            $balance->int('combat.aim_damage_percent'),
            $balance->int('combat.cover_defense'),
            $balance->int('combat.steady_hit_bonus'),
            $balance->int('combat.steady_damage_percent'),
            $balance->int('combat.bandage_heal_percent'),
            $balance->int('combat.bandage_cost'),
            $balance->int('combat.fall_back_percent'),
            $balance->int('combat.low_health_percent'),
            $enemies,
            $growth,
        );
    }

    /**
     * A role's numbers against a player of this level: its level 1 health and Attack times the
     * level's growth, rounded to the nearest whole number, halves up. Defense, XP and supplies stay.
     */
    public function enemy(Role $role, int $level = 1): EnemyStats
    {
        $stats = $this->enemies[$role->value] ?? throw new \LogicException(sprintf('No numbers for role %s.', $role->value));
        $growth = $this->growth($level);

        return new EnemyStats(
            self::percentOf($stats->health, $growth->healthPercent),
            self::percentOf($stats->attack, $growth->attackPercent),
            $stats->defense,
            $stats->xp,
            $stats->supplies,
        );
    }

    /**
     * Enemy growth against a player of this level: none at level 1, and above the last level in
     * the table, the last one's.
     */
    public function growth(int $level): EnemyGrowth
    {
        $last = array_key_last($this->growth);
        if ($level < 2 || $last === null) {
            return new EnemyGrowth();
        }

        return $this->growth[min($level, $last)] ?? new EnemyGrowth();
    }

    /**
     * The health a Bandage brings back for a player whose full health is $maxHealth: its share of
     * full health, rounded to the nearest whole number, halves up, and at least 1. A trauma kit adds
     * $bonusPercent to the share, which never goes past 100.
     */
    public function bandageHeal(int $maxHealth, int $bonusPercent = 0): int
    {
        $percent = min(100, $this->bandageHealPercent + max(0, $bonusPercent));

        return max(1, intdiv(2 * $maxHealth * $percent + 100, 200));
    }

    /**
     * What a setup adds to the next Attack's chance to hit.
     */
    public function hitBonus(Setup $setup): int
    {
        return match ($setup) {
            Setup::None => 0,
            Setup::Aimed => $this->aimHitBonus,
            Setup::Steady => $this->steadyHitBonus,
        };
    }

    /**
     * What a setup adds to the next Attack's damage, in percent. A scope adds $scopePercent to an
     * aimed shot's, and nothing to a steady one's.
     */
    public function damageBonus(Setup $setup, int $scopePercent = 0): int
    {
        return match ($setup) {
            Setup::None => 0,
            Setup::Aimed => $this->aimDamagePercent + $scopePercent,
            Setup::Steady => $this->steadyDamagePercent,
        };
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
     * A percent of an amount, rounded to the nearest whole number, halves up.
     */
    private static function percentOf(int $amount, int $percent): int
    {
        return intdiv(2 * $amount * $percent + 100, 200);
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

    /**
     * @param list<string> $problems
     */
    private static function smaller(array &$problems, string $key, int $value, string $thanKey, int $than): void
    {
        if ($value >= $than) {
            $problems[] = sprintf('%s is %d. It must be smaller than %s, %d.', $key, $value, $thanKey, $than);
        }
    }
}
