<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Combat;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\EnemyGrowth;
use FreeCountry\Game\Combat\EnemyStats;
use FreeCountry\Game\Combat\Fighter;
use FreeCountry\Game\Combat\Setup;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\PlayerRules;
use FreeCountry\Game\Role;
use FreeCountry\Game\Simulation\CarefulGear;
use FreeCountry\Support\SettingsException;
use PHPUnit\Framework\TestCase;

/**
 * The hit and damage formulas, with the numbers in config/balance.php and with small made-up ones.
 */
final class CombatRulesTest extends TestCase
{
    private const BALANCE = __DIR__ . '/../../../../config/balance.php';

    private const CONFIG = __DIR__ . '/../../../../config';

    public function testTheBalanceFileLoads(): void
    {
        $rules = self::balance();

        self::assertSame([75, 125], $rules->swingRange());
        foreach (Role::cases() as $role) {
            self::assertGreaterThan(0, $rules->enemy($role)->health, $role->value);
        }
    }

    public function testEnemiesGrowToTheLevelsPercentOfTheirLevelOneNumbers(): void
    {
        $rules = self::balance();
        $balance = Balance::load(self::BALANCE);

        self::assertEquals(new EnemyGrowth(), $rules->growth(1), 'No growth at level 1.');
        foreach (Role::cases() as $role) {
            $first = $rules->enemy($role);
            self::assertSame($balance->int('enemies.' . $role->value . '.health'), $first->health, 'Level 1 is the enemies section.');
            self::assertSame($balance->int('enemies.' . $role->value . '.attack'), $first->attack);
            foreach ([2, 5, 10] as $level) {
                $growth = $rules->growth($level);
                self::assertSame($balance->int('enemy_growth.' . $level . '.health'), $growth->healthPercent);
                self::assertSame($balance->int('enemy_growth.' . $level . '.attack'), $growth->attackPercent);

                $grown = $rules->enemy($role, $level);
                self::assertSame((int) round($first->health * $growth->healthPercent / 100), $grown->health, $role->value . ' at level ' . $level);
                self::assertSame((int) round($first->attack * $growth->attackPercent / 100), $grown->attack, $role->value . ' at level ' . $level);
                self::assertSame($first->defense, $grown->defense, 'Defense stays put.');
                self::assertSame($first->xp, $grown->xp, 'XP a win stays put.');
                self::assertSame($first->supplies, $grown->supplies, 'Supplies a win stay put.');
            }
        }
    }

    public function testGrowthRoundsToTheNearestWholeNumberHalvesUp(): void
    {
        // Every role is 30 health and 13 Attack here.
        $rules = self::small([2 => new EnemyGrowth(101, 104), 3 => new EnemyGrowth(105, 150)], new EnemyStats(30, 13, 0, 10, 30));

        // 30 x 1.01 = 30.3 rounds down, and 13 x 1.04 = 13.52 rounds up.
        self::assertSame([30, 14], [$rules->enemy(Role::Scout, 2)->health, $rules->enemy(Role::Scout, 2)->attack]);
        // 30 x 1.05 = 31.5 and 13 x 1.5 = 19.5: halves round up.
        self::assertSame([32, 20], [$rules->enemy(Role::Scout, 3)->health, $rules->enemy(Role::Scout, 3)->attack]);
    }

    public function testTheHeavyHitsAboutAsHardForItsShareOfHealthAtEveryLevel(): void
    {
        $rules = self::balance();

        // The heavy's hit, through the player's Defense, as a share of their full health, wearing
        // Dutch's tier: 21 x 20 / 26 = 16.2 of 100 at level 1, 63 x 20 / 39 = 32.3 of 190 at level 10.
        self::assertSame(16, $rules->damage($rules->enemy(Role::Heavy)->attack, 6, 100));
        self::assertSame(63, $rules->enemy(Role::Heavy, 10)->attack);
        self::assertSame(32, $rules->damage($rules->enemy(Role::Heavy, 10)->attack, 19, 100));
    }

    public function testAboveTheTablesLastLevelTheLastLevelsGrowthHolds(): void
    {
        $rules = self::small([2 => new EnemyGrowth(150, 200)]);

        self::assertSame([30, 16], [$rules->enemy(Role::Scout, 2)->health, $rules->enemy(Role::Scout, 2)->attack]);
        self::assertSame([30, 16], [$rules->enemy(Role::Scout, 255)->health, $rules->enemy(Role::Scout, 255)->attack]);
        self::assertSame([20, 8], [$rules->enemy(Role::Scout, 1)->health, $rules->enemy(Role::Scout, 1)->attack]);
        self::assertSame(20, $rules->enemy(Role::Scout, 0)->health, 'Below 1 is level 1.');
        self::assertSame(20, self::small()->enemy(Role::Scout, 10)->health, 'With no table, enemies never grow.');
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
        // Taking cover adds 45 Defense: 13 x 20 / 26 = 10, against 13 x 20 / 71 = 3.7, rounded to 4.
        self::assertSame(10, $rules->damage(13, 6, 100));
        self::assertSame(4, $rules->damage(13, 6 + $rules->coverDefense, 100));
        // A steady shot adds 10 percent: 12 x 1.1 x 20 / 22 = 12.
        self::assertSame(12, $rules->damage(12, 2, 100, $rules->steadyDamagePercent));
    }

    public function testEachSetupGivesTheNextAttackItsBonus(): void
    {
        $rules = self::balance();

        self::assertSame([0, 0], [$rules->hitBonus(Setup::None), $rules->damageBonus(Setup::None, 50)], 'No setup, no bonus, scope or not.');
        self::assertSame([30, 50], [$rules->hitBonus(Setup::Aimed), $rules->damageBonus(Setup::Aimed)]);
        self::assertSame(100, $rules->damageBonus(Setup::Aimed, 50), 'A scope adds to an aimed shot.');
        self::assertSame([15, 10], [$rules->hitBonus(Setup::Steady), $rules->damageBonus(Setup::Steady)]);
        self::assertSame(10, $rules->damageBonus(Setup::Steady, 50), 'And nothing to a steady one.');
        self::assertLessThan($rules->aimHitBonus, $rules->steadyHitBonus, 'Cover is the safe setup: its bonus is the smaller.');
        self::assertLessThan($rules->aimDamagePercent, $rules->steadyDamagePercent);
    }

    /**
     * Decision 46: a hit that lands under cover does less than half its damage, on average over the
     * swings, at every level, against every role, and it never lands more often. All told, cover
     * blocks more than three fifths of the enemy's answer. That holds in the careful player's gear,
     * and with 3 more Defense too: a drop armor and an insert.
     */
    public function testTakeCoverBlocksMostOfAHitAtEveryLevel(): void
    {
        $balance = Balance::load(self::BALANCE);
        $rules = CombatRules::fromBalance($balance);
        $armory = Armory::fromBalance($balance, Catalog::load(self::CONFIG));
        $players = PlayerRules::fromBalance($balance);
        [$low, $high] = $rules->swingRange();

        foreach (range(1, $balance->int('player.max_level')) as $level) {
            $careful = $players->stats($level, null, CarefulGear::loadout($armory, $level))->defense;
            foreach ([$careful, $careful + 3] as $defense) {
                foreach (Role::cases() as $role) {
                    $enemy = $rules->enemy($role, $level);
                    $open = 0;
                    $covered = 0;
                    for ($swing = $low; $swing <= $high; $swing++) {
                        $open += $rules->damage($enemy->attack, $defense, $swing);
                        $covered += $rules->damage($enemy->attack, $defense + $rules->coverDefense, $swing);
                    }

                    $openHit = $rules->hitChance($enemy->attack, $defense);
                    $coverHit = $rules->hitChance($enemy->attack, $defense + $rules->coverDefense);

                    $at = sprintf('A %s at level %d against Defense %d', $role->value, $level, $defense);
                    self::assertLessThan($open, 2 * $covered, $at . ': a hit that lands does under half its damage.');
                    self::assertLessThanOrEqual($openHit, $coverHit, $at . ': and it never lands more often.');
                    self::assertLessThan(2 * $openHit * $open, 5 * $coverHit * $covered, $at . ': more than three fifths of the answer blocked, all told.');
                }
            }
        }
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
            new CombatRules(70, 2, 60, 50, 120, 20, 30, 50, 10, 30, 60, 0, 20, 60, 30, ['scout' => $stats], [2 => new EnemyGrowth(-1)]);
            self::fail('Bad numbers must be refused.');
        } catch (SettingsException $exception) {
            $message = $exception->getMessage();
        }

        foreach ([
            "The fight numbers in the balance file don't work:",
            'combat.bandage_heal_percent is 0. It must be 1 to 100.',
            'enemy_growth.2.health is -1. It must be 100 to 1000.',
            'combat.max_hit_percent is 50. It must be 60 to 100.',
            'combat.damage_spread_percent is 120. It must be 0 to 99.',
            'combat.steady_hit_bonus is 30. It must be smaller than combat.aim_hit_bonus, 30.',
            'combat.steady_damage_percent is 60. It must be smaller than combat.aim_damage_percent, 50.',
            'enemies.scout.health is 0. It must be 1 to 100000.',
            'enemies.rifleman is missing.',
            'enemies.heavy is missing.',
        ] as $expected) {
            self::assertStringContainsString($expected, $message);
        }
    }

    public function testTheGrowthTableRunsFromLevelTwoInOrderAndNeverDrops(): void
    {
        $messages = [];
        foreach ([
            [2 => new EnemyGrowth(120, 110), 3 => new EnemyGrowth(115, 1001)],
            [3 => new EnemyGrowth(120, 110)],
            [2 => new EnemyGrowth(99, 100)],
        ] as $growth) {
            try {
                self::small($growth);
                self::fail('A bad growth table must be refused.');
            } catch (SettingsException $exception) {
                $messages[] = $exception->getMessage();
            }
        }

        self::assertStringContainsString('enemy_growth.3.health is 115. It must be 120 to 1000.', $messages[0], 'Enemies never get weaker.');
        self::assertStringContainsString('enemy_growth.3.attack is 1001. It must be 110 to 1000.', $messages[0]);
        self::assertStringContainsString('enemy_growth must give each level from 2 up, in order, with no gaps.', $messages[1]);
        self::assertStringContainsString('enemy_growth.2.health is 99. It must be 100 to 1000.', $messages[2], 'Never below level 1.');
    }

    public function testTheBalanceFilesGrowthTableMustGiveEveryLevelUpToTheTop(): void
    {
        $data = require self::BALANCE;
        self::assertIsArray($data);
        $player = $data['player'];
        self::assertIsArray($player);
        $player['max_level'] = 11;
        $data['player'] = $player;

        $this->expectException(SettingsException::class);
        $this->expectExceptionMessage('enemy_growth must give each level from 2 to player.max_level (11), in order.');
        CombatRules::fromBalance(new Balance($data));
    }

    /**
     * Small made-up numbers: every role is 20 health, 8 Attack and 0 Defense, or $stats, and grows
     * by $growth. Take cover adds 30 Defense and steadies the next Attack by 4 to hit and 20
     * percent more damage, against Aim's 30 and 50.
     *
     * @param array<int, EnemyGrowth> $growth Keyed by level, from 2 up. Empty for no growth.
     */
    public static function small(array $growth = [], ?EnemyStats $stats = null): CombatRules
    {
        $stats ??= new EnemyStats(20, 8, 0, 10, 30);

        return new CombatRules(70, 2, 40, 95, 20, 20, 30, 50, 30, 4, 20, 15, 20, 60, 30, [
            'scout' => $stats,
            'rifleman' => $stats,
            'specialist' => $stats,
            'heavy' => $stats,
        ], $growth);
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
