<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Combat;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\EnemyStats;
use FreeCountry\Game\Combat\Fighter;
use FreeCountry\Game\Growth;
use FreeCountry\Game\Role;
use FreeCountry\Support\SettingsException;
use PHPUnit\Framework\TestCase;

/**
 * The hit and damage formulas, with the numbers in config/balance.php and with small made-up ones.
 */
final class CombatRulesTest extends TestCase
{
    private const BALANCE = __DIR__ . '/../../../../config/balance.php';

    public function testTheBalanceFileLoads(): void
    {
        $rules = self::balance();

        self::assertSame([75, 125], $rules->swingRange());
        foreach (Role::cases() as $role) {
            self::assertGreaterThan(0, $rules->enemy($role)->health, $role->value);
        }
    }

    public function testEnemiesGrowByTheirRolesStepForEveryLevelAboveOne(): void
    {
        $rules = self::balance();
        $balance = Balance::load(self::BALANCE);

        foreach (Role::cases() as $role) {
            $first = $rules->enemy($role);
            $step = $rules->enemyGrowth($role);
            self::assertSame($balance->int('enemies.' . $role->value . '.health'), $first->health, 'Level 1 is the enemies section.');
            self::assertSame($balance->int('enemy_growth.' . $role->value . '.attack'), $step->attack);
            foreach ([2, 5, 10] as $level) {
                $grown = $rules->enemy($role, $level);
                self::assertSame($first->health + ($level - 1) * $step->health, $grown->health, $role->value . ' at level ' . $level);
                self::assertSame($first->attack + ($level - 1) * $step->attack, $grown->attack, $role->value . ' at level ' . $level);
                self::assertSame($first->defense + ($level - 1) * $step->defense, $grown->defense, $role->value . ' at level ' . $level);
                self::assertSame($first->xp, $grown->xp, 'XP a win stays put.');
                self::assertSame($first->supplies, $grown->supplies, 'Supplies a win stay put.');
            }
        }
    }

    public function testTheHeavyHitsAboutAsHardForItsShareOfHealthAtEveryLevel(): void
    {
        $rules = self::balance();

        // The heavy's hit, through the player's Defense, as a share of their full health, wearing
        // Dutch's tier: 20 x 20 / 26 = 15.4 of 100 at level 1, 56 x 20 / 39 = 28.7 of 190 at level 10.
        self::assertSame(15, $rules->damage($rules->enemy(Role::Heavy)->attack, 6, 100));
        self::assertSame(29, $rules->damage($rules->enemy(Role::Heavy, 10)->attack, 19, 100));
    }

    public function testEnemiesStopGrowingAtTheLevelColumnsLimit(): void
    {
        $rules = self::small(new Growth(1, 1, 1));

        self::assertSame(20 + 254, $rules->enemy(Role::Scout, 255)->health);
        self::assertSame(20 + 254, $rules->enemy(Role::Scout, 1000)->health);
        self::assertSame(20, $rules->enemy(Role::Scout, 0)->health, 'Below 1 is level 1.');
    }

    public function testABandageHealsAShareOfFullHealthRoundedAndAtLeastOne(): void
    {
        $rules = self::small();

        // bandage_heal_percent 15.
        self::assertSame(15, $rules->bandageHeal(100));
        self::assertSame(29, $rules->bandageHeal(190), '28.5 rounds up.');
        self::assertSame(1, $rules->bandageHeal(2), '0.3 rounds down, and a bandage heals at least 1.');
    }

    public function testTheChanceToHitGrowsWithAttackOverDefense(): void
    {
        $rules = self::balance();

        // hit_percent 75, plus 2 for each point of Attack over Defense, kept between 40 and 95.
        self::assertSame(75, $rules->hitChance(10, 10));
        self::assertSame(79, $rules->hitChance(8, 6));
        self::assertSame(71, $rules->hitChance(10, 12));
        self::assertSame(95, $rules->hitChance(12, 2), 'Never above max_hit_percent.');
        self::assertSame(40, $rules->hitChance(1, 100), 'Never below min_hit_percent.');
        self::assertSame(95, $rules->hitChance(8, 6, 30), 'An aim bonus adds, and the cap still holds.');
        self::assertSame(89, $rules->hitChance(8, 6, 10));
    }

    public function testDamageIsAttackTimesTheSwingTimesArmorOverArmorPlusDefense(): void
    {
        $rules = self::balance();

        // armor 20: 12 x 20 / (20 + 2) = 10.9, rounded to 11.
        self::assertSame(11, $rules->damage(12, 2, 100));
        // 20 x 0.75 x 20 / 26 = 11.54, rounded to 12.
        self::assertSame(12, $rules->damage(20, 6, 75));
        // 20 x 1.25 x 20 / 26 = 19.2, rounded to 19.
        self::assertSame(19, $rules->damage(20, 6, 125));
        // An aimed shot adds 50 percent: 12 x 1.5 x 20 / 22 = 16.4, rounded to 16.
        self::assertSame(16, $rules->damage(12, 2, 100, 50));
        // Taking cover adds 10 Defense: 13 x 20 / 26 = 10, against 13 x 20 / 36 = 7.2.
        self::assertSame(10, $rules->damage(13, 6, 100));
        self::assertSame(7, $rules->damage(13, 16, 100));
    }

    public function testDamageRoundsHalvesUpAndIsAtLeastOne(): void
    {
        $rules = self::small();

        // armor 20, Defense 0: damage is Attack x the swing.
        self::assertSame(6, $rules->damage(5, 0, 110), '5.5 rounds up.');
        self::assertSame(5, $rules->damage(5, 0, 90), '4.5 rounds up.');
        self::assertSame(5, $rules->damage(5, 0, 105), '5.25 rounds down.');
        self::assertSame(1, $rules->damage(1, 1000, 80), 'A hit always does at least 1.');
    }

    public function testTheLowHealthLineIsAPercentOfFullHealthRoundedUp(): void
    {
        $rules = self::balance();

        self::assertSame(30, $rules->lowHealth(100));
        self::assertSame(30, $rules->lowHealth(99), '29.7 rounds up to 30.');
        self::assertSame(36, $rules->lowHealth(120));
    }

    public function testEveryBadNumberIsNamed(): void
    {
        $stats = new EnemyStats(0, 5, 2, 10, 30);

        try {
            new CombatRules(70, 2, 60, 50, 120, 20, 30, 50, 10, 0, 20, 60, 30, ['scout' => $stats], ['scout' => new Growth(-1)]);
            self::fail('Bad numbers must be refused.');
        } catch (SettingsException $exception) {
            $message = $exception->getMessage();
        }

        foreach ([
            "The fight numbers in the balance file don't work:",
            'combat.bandage_heal_percent is 0. It must be 1 to 100.',
            'enemy_growth.scout.health is -1. It must be 0 to 1000.',
            'combat.max_hit_percent is 50. It must be 60 to 100.',
            'combat.damage_spread_percent is 120. It must be 0 to 99.',
            'enemies.scout.health is 0. It must be 1 to 100000.',
            'enemies.rifleman is missing.',
            'enemies.heavy is missing.',
        ] as $expected) {
            self::assertStringContainsString($expected, $message);
        }
    }

    /**
     * Small made-up numbers: every role is 20 health, 8 Attack and 0 Defense, and grows by $growth.
     */
    public static function small(?Growth $growth = null): CombatRules
    {
        $stats = new EnemyStats(20, 8, 0, 10, 30);
        $growth ??= new Growth();

        return new CombatRules(70, 2, 40, 95, 20, 20, 30, 50, 10, 15, 20, 60, 30, [
            'scout' => $stats,
            'rifleman' => $stats,
            'specialist' => $stats,
            'heavy' => $stats,
        ], [
            'scout' => $growth,
            'rifleman' => $growth,
            'specialist' => $growth,
            'heavy' => $growth,
        ]);
    }

    /**
     * The player for small(): 10 Attack and 5 Defense at level 1.
     */
    public static function smallPlayer(int $health = 100, int $supplies = 0, int $maxHealth = 100): Fighter
    {
        return new Fighter($health, $maxHealth, $supplies, 10, 5);
    }

    private static function balance(): CombatRules
    {
        return CombatRules::fromBalance(Balance::load(self::BALANCE));
    }
}
