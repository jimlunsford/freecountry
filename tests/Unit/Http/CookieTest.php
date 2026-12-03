<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Http;

use FreeCountry\Http\Cookie;
use PHPUnit\Framework\TestCase;

final class CookieTest extends TestCase
{
    public function testOverHttpsACookieIsSecureHttpOnlyLaxAndLockedToTheHost(): void
    {
        $cookie = Cookie::set('fc_remember', 'abc:123', 2592000, true);

        self::assertSame('__Host-fc_remember', $cookie->name);
        self::assertSame('__Host-fc_remember=abc:123; Path=/; Max-Age=2592000; Secure; HttpOnly; SameSite=Lax', $cookie->header());
    }

    public function testOnPlainHttpThereIsNoPrefixAndNoSecureFlag(): void
    {
        self::assertSame('fc_remember=abc; Path=/; Max-Age=60; HttpOnly; SameSite=Lax', Cookie::set('fc_remember', 'abc', 60, false)->header());
    }

    public function testClearingSetsAnEmptyValueThatExpiresAtOnce(): void
    {
        $cookie = Cookie::clear('fc_remember', true);

        self::assertTrue($cookie->isClear());
        self::assertSame('__Host-fc_remember=; Path=/; Max-Age=0; Secure; HttpOnly; SameSite=Lax', $cookie->header());
    }

    public function testRefusesValuesThatCouldBreakTheHeader(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Cookie::set('fc_remember', "abc\r\nSet-Cookie: x=y", 60, true);
    }
}
