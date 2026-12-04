<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\View;

use FreeCountry\View\Hud;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HudTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function bars(): iterable
    {
        yield 'empty' => [0, 10, 0];
        yield 'full' => [10, 10, 10];
        yield 'half' => [5, 10, 5];
        yield 'one point left still shows' => [1, 100, 1];
        yield 'almost full is not full' => [99, 100, 9];
        yield 'over the top is full' => [12, 10, 10];
        yield 'below zero is empty' => [-3, 10, 0];
        yield 'no maximum is empty' => [5, 0, 0];
    }

    #[DataProvider('bars')]
    public function testLightsTheRightSegments(int $value, int $max, int $lit): void
    {
        self::assertSame($lit, Hud::litSegments($value, $max));
    }

    public function testShowsTimeLeftAsATimer(): void
    {
        self::assertSame('17:59:12', Hud::countdown(17 * 3600 + 59 * 60 + 12));
        self::assertSame('00:00:59', Hud::countdown(59));
        self::assertSame('24:30:00', Hud::countdown(24 * 3600 + 30 * 60), 'The day the clocks fall back lasts 25 hours.');
        self::assertSame('00:00:00', Hud::countdown(-5));
    }

    public function testSaysTimeLeftInWords(): void
    {
        self::assertSame('17 hours 59 minutes', Hud::duration(17 * 3600 + 59 * 60 + 12));
        self::assertSame('1 hour 1 minute', Hud::duration(3600 + 60));
        self::assertSame('2 hours', Hud::duration(7200));
        self::assertSame('5 minutes', Hud::duration(300));
        self::assertSame('less than a minute', Hud::duration(59));
        self::assertSame('less than a minute', Hud::duration(-1));
    }

    public function testPadsReadouts(): void
    {
        self::assertSame('007', Hud::pad(7));
        self::assertSame('07', Hud::pad(7, 2));
        self::assertSame('-007', Hud::pad(-7));
        self::assertSame('1234', Hud::pad(1234));
    }
}
