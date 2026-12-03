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

    public function testPadsReadouts(): void
    {
        self::assertSame('007', Hud::pad(7));
        self::assertSame('07', Hud::pad(7, 2));
        self::assertSame('-007', Hud::pad(-7));
        self::assertSame('1234', Hud::pad(1234));
    }
}
