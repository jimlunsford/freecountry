<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Clock;

use FreeCountry\Balance\Balance;
use FreeCountry\Clock\GameClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GameClockTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function moments(): iterable
    {
        yield 'winter morning' => ['2026-01-15 09:05:00', '0405', 'EST'];
        yield 'summer morning' => ['2026-07-01 08:00:00', '0400', 'EDT'];
        yield 'midnight is 0000' => ['2026-01-15 05:00:00', '0000', 'EST'];
        yield 'late evening' => ['2026-01-16 04:59:00', '2359', 'EST'];
        yield 'just before spring forward' => ['2026-03-08 06:59:00', '0159', 'EST'];
        yield 'just after spring forward' => ['2026-03-08 07:00:00', '0300', 'EDT'];
    }

    #[DataProvider('moments')]
    public function testShowsGameTimeOnA24HourClock(string $utc, string $time, string $zone): void
    {
        $clock = new GameClock('America/New_York');
        $moment = new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));

        self::assertSame($time, $clock->time($moment));
        self::assertSame($zone, $clock->zoneLabel($moment));
    }

    public function testNowComesFromTheInjectedClockInGameTime(): void
    {
        $clock = new GameClock(
            'America/New_York',
            static fn (): \DateTimeImmutable => new \DateTimeImmutable('2026-12-03 09:00:00', new \DateTimeZone('UTC')),
        );

        $now = $clock->now();

        self::assertSame('2026-12-03 04:00', $now->format('Y-m-d H:i'));
        self::assertSame('America/New_York', $now->getTimezone()->getName());
    }

    public function testTheZoneComesFromTheBalanceFile(): void
    {
        $clock = GameClock::fromBalance(new Balance(['clock' => ['timezone' => 'America/New_York']]));

        self::assertSame('America/New_York', $clock->zone()->getName());
    }

    public function testAnUnknownZoneIsAnError(): void
    {
        $this->expectException(\Exception::class);

        new GameClock('Mars/Olympus_Mons');
    }
}
