<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Balance;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Size;
use FreeCountry\Support\SettingsException;
use PHPUnit\Framework\TestCase;

final class BalanceTest extends TestCase
{
    private const FILE = __DIR__ . '/../../../config/balance.php';

    public function testTheBalanceFileLoads(): void
    {
        self::assertTrue(Balance::load(self::FILE)->has('patrol.per_day'));
    }

    public function testTheClockSettingsAreValid(): void
    {
        $balance = Balance::load(self::FILE);

        self::assertSame('America/New_York', $balance->string('clock.timezone'));
        self::assertMatchesRegularExpression(
            '/\A(?:[01]\d|2[0-3])[0-5]\d\z/',
            $balance->string('clock.daily_reset'),
            'The reset time is a 24-hour clock time like 0400.',
        );
    }

    public function testTheNumbersAreSensible(): void
    {
        $balance = Balance::load(self::FILE);

        self::assertSame(15, $balance->int('patrol.per_day'), 'Phase 2 target: 15 patrols a day.');
        self::assertGreaterThan(1, $balance->int('player.max_health'));
        self::assertGreaterThan(1, $balance->int('player.max_level'));
        self::assertGreaterThanOrEqual(0, $balance->int('economy.starting_supplies'));
    }

    public function testEveryEventSizeAndChanceHasANumber(): void
    {
        $balance = Balance::load(self::FILE);

        $chance = $balance->int('events.sometimes_percent');
        self::assertGreaterThan(0, $chance);
        self::assertLessThan(50, $chance, '"Sometimes" must be less likely than "usually".');

        foreach (Size::cases() as $size) {
            self::assertGreaterThan(0, $balance->int('events.supplies.' . $size->value));
            $health = $balance->int('events.health_percent.' . $size->value);
            self::assertGreaterThan(0, $health);
            self::assertLessThan(100, $health);
        }
        self::assertLessThan($balance->int('events.supplies.medium'), $balance->int('events.supplies.small'));
        self::assertLessThan($balance->int('events.health_percent.medium'), $balance->int('events.health_percent.small'));
    }

    public function testPatrolsFightsAndHealingHaveTheirNumbers(): void
    {
        $balance = Balance::load(self::FILE);

        foreach (['quiet', 'patrol', 'hunt'] as $risk) {
            $at = 'patrol.risks.' . $risk;
            self::assertGreaterThan(0, $balance->int($at . '.event_percent'), $risk);
            self::assertGreaterThan(0, $balance->int($at . '.pay_percent'), $risk);
            self::assertSame(['scout', 'rifleman', 'specialist', 'heavy'], array_keys($balance->array($at . '.roles')), $risk);
        }
        self::assertSame(50, $balance->int('patrol.risks.quiet.pay_percent'), 'Quiet pays half.');
        self::assertSame(100, $balance->int('patrol.risks.patrol.pay_percent'));
        self::assertSame(200, $balance->int('patrol.risks.hunt.pay_percent'), 'Hunt pays double.');

        foreach (['attack', 'defense'] as $stat) {
            self::assertGreaterThan(0, $balance->int('player.' . $stat));
        }
        foreach (['scout', 'rifleman', 'specialist', 'heavy'] as $role) {
            foreach (['health', 'attack', 'defense', 'xp', 'supplies'] as $stat) {
                self::assertGreaterThanOrEqual(0, $balance->int('enemies.' . $role . '.' . $stat), $role . ' ' . $stat);
            }
        }
        self::assertGreaterThan(0, $balance->int('combat.low_health_percent'));
        self::assertGreaterThan(0, $balance->int('healing.aid_station_supplies_per_health'));
        self::assertSame(240, $balance->int('healing.natural_minutes_to_full'), 'Empty to full in about 4 hours.');
    }

    public function testAskingForTheWrongTypeFailsLoudly(): void
    {
        $this->expectException(SettingsException::class);
        $this->expectExceptionMessage('The balance setting "patrol.per_day" must be a string, got int.');

        Balance::load(self::FILE)->string('patrol.per_day');
    }

    public function testAMissingSettingFailsLoudly(): void
    {
        $this->expectException(SettingsException::class);
        $this->expectExceptionMessage('Missing balance setting "patrol.per_week".');

        Balance::load(self::FILE)->int('patrol.per_week');
    }

    public function testAMissingFileIsReported(): void
    {
        $this->expectException(SettingsException::class);

        Balance::load('/no/such/balance.php');
    }

    public function testWholeNumbersCountAsNumbers(): void
    {
        $balance = new Balance(['combat' => ['crit_multiplier' => 2]]);

        self::assertSame(2.0, $balance->float('combat.crit_multiplier'));
    }
}
