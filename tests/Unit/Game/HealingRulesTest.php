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

        self::assertSame(100, $rules->aidStationFullHeal);
        self::assertSame(240, $rules->naturalMinutesToFull, 'Empty to full in about 4 hours.');
        self::assertSame(100, $rules->aidStationPrice(100, 100), 'A full heal.');
        self::assertSame(0, $rules->aidStationPrice(-5, 100));
    }

    public function testAFullHealCostsTheSameAtEveryLevelAndAPartHealItsShare(): void
    {
        $rules = new HealingRules(100, 240);

        self::assertSame(100, $rules->aidStationPrice(100, 100));
        self::assertSame(100, $rules->aidStationPrice(190, 190), 'Full health 190 at level 10: still 100.');
        self::assertSame(30, $rules->aidStationPrice(30, 100));
        self::assertSame(50, $rules->aidStationPrice(95, 190), 'Half of full health is half the price.');
        self::assertSame(1, $rules->aidStationPrice(1, 190), 'A part of a supply rounds up.');
    }

    public function testANurseHealsMoreForTheSameSupplies(): void
    {
        $rules = new HealingRules(100, 240);

        // 20 percent more healing: 100 health for 100 x 100 / 120 = 83.3, rounded up to 84.
        self::assertSame(84, $rules->aidStationPrice(100, 100, 20));
        $heal = $rules->aidStationHeal(100, 100, 50, 0, 20);
        self::assertSame([60, 50, 50, 0], [$heal->health, $heal->cost, $heal->fromCarried, $heal->fromStash], '50 supplies heal 60.');
    }

    public function testNaturalHealingBringsHealthBackAtASteadyRate(): void
    {
        $rules = new HealingRules(100, 240);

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
        $rules = new HealingRules(100, 240);

        self::assertSame(144, $rules->naturalSeconds(1, 100));
        self::assertSame(3600, $rules->naturalSeconds(25, 100));
        self::assertSame(0, $rules->naturalSeconds(0, 100));
        self::assertSame(14400, $rules->naturalSeconds(100, 100));
        foreach ([1, 7, 33, 99] as $health) {
            $seconds = (new HealingRules(100, 7))->naturalSeconds($health, 100);
            self::assertSame($health, (new HealingRules(100, 7))->naturalHealing($seconds, 100), 'Enough for ' . $health);
            self::assertSame($health - 1, (new HealingRules(100, 7))->naturalHealing($seconds - 1, 100), 'And no fewer seconds for ' . $health);
        }
    }

    public function testTheAidStationHealsToFullPayingFromWhatIsCarriedFirst(): void
    {
        $heal = (new HealingRules(100, 240))->aidStationHeal(60, 100, 100, 50);

        self::assertSame([60, 60, 60, 60, 0], [$heal->health, $heal->missing, $heal->cost, $heal->fromCarried, $heal->fromStash]);
        self::assertFalse($heal->isPartial());
    }

    public function testTheStashPaysWhatCarriedSuppliesDoNot(): void
    {
        $heal = (new HealingRules(100, 240))->aidStationHeal(60, 100, 25, 50);

        self::assertSame([60, 60, 25, 35], [$heal->health, $heal->cost, $heal->fromCarried, $heal->fromStash]);
        self::assertFalse($heal->isPartial());
    }

    public function testAHealGoesAsFarAsTheSuppliesReach(): void
    {
        $rules = new HealingRules(100, 240);

        $partial = $rules->aidStationHeal(60, 100, 10, 15);
        self::assertSame([25, 60, 25, 10, 15], [$partial->health, $partial->missing, $partial->cost, $partial->fromCarried, $partial->fromStash]);
        self::assertTrue($partial->isPartial());

        $none = $rules->aidStationHeal(60, 100, 0, 0);
        self::assertSame([0, 0, 0, 0], [$none->health, $none->cost, $none->fromCarried, $none->fromStash]);
    }

    public function testAtLevelTenASupplyBuysMoreThanAPointAndNeverCostsMoreThanTheSupplies(): void
    {
        $rules = new HealingRules(100, 240);

        $full = $rules->aidStationHeal(190, 190, 100, 0);
        self::assertSame([190, 100], [$full->health, $full->cost], 'A full heal from empty is still 100.');

        // 11 supplies buy 11 x 190 / 100 = 20.9, so 20 points, for 20 x 100 / 190 = 10.5, rounded up.
        $heal = $rules->aidStationHeal(60, 190, 7, 4);
        self::assertSame([20, 11, 7, 4], [$heal->health, $heal->cost, $heal->fromCarried, $heal->fromStash]);

        foreach ([1, 3, 37, 99] as $supplies) {
            $heal = $rules->aidStationHeal(190, 190, $supplies, 0);
            self::assertLessThanOrEqual($supplies, $heal->cost, $supplies . ' supplies');
            self::assertSame($heal->cost, $rules->aidStationPrice($heal->health, 190));
        }
    }

    public function testFullHealthNeedsNoHealAndAFreeStationChargesNothing(): void
    {
        $full = (new HealingRules(100, 240))->aidStationHeal(0, 100, 50, 50);
        self::assertSame([0, 0, 0], [$full->health, $full->cost, $full->missing]);

        $free = (new HealingRules(0, 240))->aidStationHeal(60, 100, 0, 0);
        self::assertSame([60, 0, 0, 0], [$free->health, $free->cost, $free->fromCarried, $free->fromStash]);
    }

    public function testBadNumbersAreRefused(): void
    {
        $this->expectException(SettingsException::class);
        $this->expectExceptionMessage('healing.natural_minutes_to_full is 0. It must be 1 to 10080 (a week).');

        new HealingRules(100, 0);
    }
}
