<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Account;

use FreeCountry\Account\AgeGate;
use PHPUnit\Framework\TestCase;

final class AgeGateTest extends TestCase
{
    public function testThirteenOnlyCountsOnceTheBirthMonthIsOver(): void
    {
        $today = new \DateTimeImmutable('2026-12-03', new \DateTimeZone('America/New_York'));

        self::assertTrue(AgeGate::oldEnough(11, 2013, $today), 'Thirteen since November.');
        self::assertFalse(AgeGate::oldEnough(12, 2013, $today), 'The birthday may still be later this month.');
        self::assertFalse(AgeGate::oldEnough(1, 2014, $today));
        self::assertTrue(AgeGate::oldEnough(6, 1980, $today));
    }

    public function testTheNextMonthLetsTheDecemberBirthdayIn(): void
    {
        $january = new \DateTimeImmutable('2027-01-01', new \DateTimeZone('America/New_York'));

        self::assertTrue(AgeGate::oldEnough(12, 2013, $january));
    }

    public function testOffersYearsFromThisYearBack110Years(): void
    {
        $years = AgeGate::years(new \DateTimeImmutable('2026-12-03'));

        self::assertSame(2026, $years[0]);
        self::assertSame(1916, $years[count($years) - 1]);
    }

    public function testExplainsMissingOrImpossibleAnswers(): void
    {
        $today = new \DateTimeImmutable('2026-12-03');

        self::assertSame('Pick the month you were born.', AgeGate::problem(null, 2000, $today));
        self::assertSame('Pick the month you were born.', AgeGate::problem(13, 2000, $today));
        self::assertSame('Pick the year you were born.', AgeGate::problem(5, null, $today));
        self::assertSame('Pick the year you were born.', AgeGate::problem(5, 1800, $today));
        self::assertStringContainsString('hasn\'t happened yet', (string) AgeGate::problem(12, 2027 - 1, new \DateTimeImmutable('2026-11-03')));
        self::assertNull(AgeGate::problem(5, 2000, $today));
    }
}
