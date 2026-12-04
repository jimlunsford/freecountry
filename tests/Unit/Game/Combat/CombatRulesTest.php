<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Combat;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\EnemyStats;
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

        self::assertSame(12, $rules->playerAttack);
        self::assertSame(6, $rules->playerDefense);
        self::assertSame([75, 125], $rules->swingRange());
        foreach (Role::cases() as $role) {
            self::assertGreaterThan(0, $rules->enemy($role)->health, $role->value);
        }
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
            new CombatRules(0, 5, 70, 2, 60, 50, 120, 20, 30, 50, 10, 15, 20, 60, 30, ['scout' => $stats]);
            self::fail('Bad numbers must be refused.');
        } catch (SettingsException $exception) {
            $message = $exception->getMessage();
        }

        foreach ([
            "The fight numbers in the balance file don't work:",
            'player.attack is 0. It must be 1 to 1000.',
            'combat.max_hit_percent is 50. It must be 60 to 100.',
            'combat.damage_spread_percent is 120. It must be 0 to 99.',
            'enemies.scout.health is 0. It must be 1 to 100000.',
            'enemies.rifleman is missing.',
            'enemies.heavy is missing.',
        ] as $expected) {
            self::assertStringContainsString($expected, $message);
        }
    }

    public static function small(): CombatRules
    {
        $stats = new EnemyStats(20, 8, 0, 10, 30);

        return new CombatRules(10, 5, 70, 2, 40, 95, 20, 20, 30, 50, 10, 15, 20, 60, 30, [
            'scout' => $stats,
            'rifleman' => $stats,
            'specialist' => $stats,
            'heavy' => $stats,
        ]);
    }

    private static function balance(): CombatRules
    {
        return CombatRules::fromBalance(Balance::load(self::BALANCE));
    }
}
