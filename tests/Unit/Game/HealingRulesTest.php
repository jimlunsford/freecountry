<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\HealingRules;
use FreeCountry\Support\SettingsException;
use PHPUnit\Framework\TestCase;

final class HealingRulesTest extends TestCase
{
    public function testTheBalanceFileSetsTheAidStationsPriceAndNaturalHealing(): void
    {
        $rules = HealingRules::fromBalance(Balance::load(__DIR__ . '/../../../config/balance.php'));

        self::assertSame(1, $rules->aidStationSuppliesPerHealth);
        self::assertSame(240, $rules->naturalMinutesToFull, 'Empty to full in about 4 hours.');
        self::assertSame(100, $rules->aidStationPrice(100), 'A full heal.');
        self::assertSame(0, $rules->aidStationPrice(-5));
    }

    public function testThePriceIsPerPointOfHealth(): void
    {
        self::assertSame(60, (new HealingRules(2, 240))->aidStationPrice(30));
    }

    public function testBadNumbersAreRefused(): void
    {
        $this->expectException(SettingsException::class);
        $this->expectExceptionMessage('healing.natural_minutes_to_full is 0. It must be 1 to 10080 (a week).');

        new HealingRules(1, 0);
    }
}
