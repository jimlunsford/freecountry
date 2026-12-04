<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Support;

use FreeCountry\Support\Flash;
use FreeCountry\Tests\Support\ArraySessionStore;
use PHPUnit\Framework\TestCase;

final class FlashTest extends TestCase
{
    public function testANoticeShowsOnce(): void
    {
        $flash = new Flash(new ArraySessionStore());
        self::assertFalse($flash->hasNotice());

        $flash->set(Flash::DONE, 'Stashed 20 supplies.');
        self::assertTrue($flash->hasNotice());
        self::assertSame(['kind' => 'done', 'text' => 'Stashed 20 supplies.'], $flash->take());
        self::assertFalse($flash->hasNotice());
        self::assertNull($flash->take());
    }

    public function testAResultIsKeptApartFromTheNoticeAndShowsOnce(): void
    {
        $flash = new Flash(new ArraySessionStore());
        self::assertFalse($flash->hasResult('heal'));

        $flash->setResult('heal', ['health' => 60, 'cost' => 60]);
        $flash->set(Flash::INFO, 'A later notice.');
        self::assertTrue($flash->hasResult('heal'));
        self::assertFalse($flash->hasResult('other'));

        self::assertSame(['health' => 60, 'cost' => 60], $flash->takeResult('heal'), 'A notice set later does not replace it.');
        self::assertFalse($flash->hasResult('heal'));
        self::assertNull($flash->takeResult('heal'));
        self::assertSame('A later notice.', $flash->take()['text'] ?? null);
    }

    public function testAResultThatIsNotWholeNumbersIsDropped(): void
    {
        $session = new ArraySessionStore(['flash_result.heal' => ['health' => '60']]);
        $flash = new Flash($session);

        self::assertNull($flash->takeResult('heal'));
        self::assertSame([], $session->data, 'And removed.');
    }
}
