<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game;

use FreeCountry\Account\Background;
use FreeCountry\Balance\Balance;
use FreeCountry\Game\BackgroundBonuses;
use FreeCountry\Support\SettingsException;
use PHPUnit\Framework\TestCase;

/**
 * Each background's small bonus, and that it goes to that background only.
 */
final class BackgroundBonusesTest extends TestCase
{
    private const BALANCE = __DIR__ . '/../../../config/balance.php';

    public function testEachBonusGoesToItsBackgroundOnly(): void
    {
        $bonuses = BackgroundBonuses::fromBalance(Balance::load(self::BALANCE));
        $each = [
            'trade' => [Background::Mechanic, 10, $bonuses->tradePercent(...)],
            'heal' => [Background::Nurse, 20, $bonuses->healPercent(...)],
            'supplies' => [Background::Hunter, 10, $bonuses->suppliesPercent(...)],
            'first move' => [Background::Cop, 15, $bonuses->firstMovePercent(...)],
            'damage' => [Background::Veteran, 2, $bonuses->damagePercent(...)],
            'health' => [Background::Farmer, 2, $bonuses->healthPercent(...)],
            'damage taken' => [Background::Firefighter, 2, $bonuses->damageTakenPercent(...)],
        ];

        foreach ($each as $bonus => [$owner, $percent, $get]) {
            foreach ([...Background::cases(), null] as $background) {
                $expected = $background === $owner ? $percent : 0;
                self::assertSame($expected, $get($background), $bonus . ' for ' . ($background->value ?? 'no background'));
            }
        }
    }

    public function testAHuntersWinPaysALittleMore(): void
    {
        $bonuses = BackgroundBonuses::fromBalance(Balance::load(self::BALANCE));

        self::assertSame(33, $bonuses->winSupplies(30, Background::Hunter), '30 and 10 percent.');
        self::assertSame(50, $bonuses->winSupplies(45, Background::Hunter), '49.5 rounds up.');
        self::assertSame(45, $bonuses->winSupplies(45, Background::Nurse));
        self::assertSame(45, $bonuses->winSupplies(45, null));
    }

    public function testAPercentRoundsHalvesUp(): void
    {
        self::assertSame(102, BackgroundBonuses::plusPercent(100, 2));
        self::assertSame(194, BackgroundBonuses::plusPercent(190, 2), '193.8 rounds up.');
        self::assertSame(112, BackgroundBonuses::plusPercent(110, 2), '112.2 rounds down.');
        self::assertSame(21, BackgroundBonuses::plusPercent(14, 50), '21 exactly.');
        self::assertSame(2, BackgroundBonuses::plusPercent(1, 50), '1.5 rounds up.');
        self::assertSame(7, BackgroundBonuses::plusPercent(7, 0));
    }

    public function testEveryBadNumberIsNamed(): void
    {
        try {
            new BackgroundBonuses(100, -1, 0, 101, 0, 0, 100);
            self::fail('Bad numbers must be refused.');
        } catch (SettingsException $exception) {
            $message = $exception->getMessage();
        }

        foreach ([
            "The background numbers in the balance file don't work:",
            'backgrounds.mechanic.trade_percent is 100. It must be 0 to 99.',
            'backgrounds.nurse.heal_percent is -1. It must be 0 to 1000.',
            'backgrounds.cop.first_move_percent is 101. It must be 0 to 100.',
            'backgrounds.firefighter.damage_taken_percent is 100. It must be 0 to 99.',
        ] as $expected) {
            self::assertStringContainsString($expected, $message);
        }
    }
}
