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

    public function testNaturalHealingBringsHealthBackAtASteadyRate(): void
    {
        $rules = new HealingRules(1, 240);

        self::assertSame(100, $rules->naturalHealing(240 * 60, 100), 'Empty to full in 240 minutes.');
        self::assertSame(25, $rules->naturalHealing(60 * 60, 100), 'A quarter in an hour.');
        self::assertSame(1, $rules->naturalHealing(144, 100), 'A point every 144 seconds.');
        self::assertSame(0, $rules->naturalHealing(143, 100), 'Only whole points.');
        self::assertSame(200, $rules->naturalHealing(480 * 60, 100), 'Not capped: the caller caps it at full.');
        self::assertSame(50, $rules->naturalHealing(240 * 60, 50), 'The rate follows full health.');
        self::assertSame(0, $rules->naturalHealing(0, 100));
        self::assertSame(0, $rules->naturalHealing(-60, 100), 'A clock in the future heals nothing.');
    }

    public function testNaturalSecondsIsTheFewestThatBringBackSoMuch(): void
    {
        $rules = new HealingRules(1, 240);

        self::assertSame(144, $rules->naturalSeconds(1, 100));
        self::assertSame(3600, $rules->naturalSeconds(25, 100));
        self::assertSame(0, $rules->naturalSeconds(0, 100));
        self::assertSame(14400, $rules->naturalSeconds(100, 100));
        foreach ([1, 7, 33, 99] as $health) {
            $seconds = (new HealingRules(1, 7))->naturalSeconds($health, 100);
            self::assertSame($health, (new HealingRules(1, 7))->naturalHealing($seconds, 100), 'Enough for ' . $health);
            self::assertSame($health - 1, (new HealingRules(1, 7))->naturalHealing($seconds - 1, 100), 'And no fewer seconds for ' . $health);
        }
    }

    public function testTheAidStationHealsToFullPayingFromWhatIsCarriedFirst(): void
    {
        $heal = (new HealingRules(1, 240))->aidStationHeal(60, 100, 50);

        self::assertSame([60, 60, 60, 60, 0], [$heal->health, $heal->missing, $heal->cost, $heal->fromCarried, $heal->fromStash]);
        self::assertFalse($heal->isPartial());
    }

    public function testTheStashPaysWhatCarriedSuppliesDoNot(): void
    {
        $heal = (new HealingRules(1, 240))->aidStationHeal(60, 25, 50);

        self::assertSame([60, 60, 25, 35], [$heal->health, $heal->cost, $heal->fromCarried, $heal->fromStash]);
        self::assertFalse($heal->isPartial());
    }

    public function testAHealGoesAsFarAsTheSuppliesReach(): void
    {
        $rules = new HealingRules(1, 240);

        $partial = $rules->aidStationHeal(60, 10, 15);
        self::assertSame([25, 60, 25, 10, 15], [$partial->health, $partial->missing, $partial->cost, $partial->fromCarried, $partial->fromStash]);
        self::assertTrue($partial->isPartial());

        $none = $rules->aidStationHeal(60, 0, 0);
        self::assertSame([0, 0, 0, 0], [$none->health, $none->cost, $none->fromCarried, $none->fromStash]);
    }

    public function testAtTwoSuppliesAPointAnOddSupplyIsLeft(): void
    {
        $heal = (new HealingRules(2, 240))->aidStationHeal(60, 7, 4);

        self::assertSame([5, 10, 7, 3], [$heal->health, $heal->cost, $heal->fromCarried, $heal->fromStash], '11 supplies buy 5 points, for 10.');
    }

    public function testFullHealthNeedsNoHealAndAFreeStationChargesNothing(): void
    {
        $full = (new HealingRules(1, 240))->aidStationHeal(0, 50, 50);
        self::assertSame([0, 0, 0], [$full->health, $full->cost, $full->missing]);

        $free = (new HealingRules(0, 240))->aidStationHeal(60, 0, 0);
        self::assertSame([60, 0, 0, 0], [$free->health, $free->cost, $free->fromCarried, $free->fromStash]);
    }

    public function testBadNumbersAreRefused(): void
    {
        $this->expectException(SettingsException::class);
        $this->expectExceptionMessage('healing.natural_minutes_to_full is 0. It must be 1 to 10080 (a week).');

        new HealingRules(1, 0);
    }
}
