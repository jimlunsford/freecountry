<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Security;

use FreeCountry\Security\NativeSession;
use PHPUnit\Framework\TestCase;

final class NativeSessionTest extends TestCase
{
    public function testThePlainCookieIsHttpOnlyAndLax(): void
    {
        $session = new NativeSession(false);
        $params = $session->cookieParams();

        self::assertSame('fc', $session->name());
        self::assertTrue($params['httponly']);
        self::assertSame('Lax', $params['samesite']);
        self::assertFalse($params['secure']);
    }

    public function testTheSecureCookieMeetsTheHostPrefixRules(): void
    {
        $session = new NativeSession(true);
        $params = $session->cookieParams();

        self::assertSame('__Host-fc', $session->name());
        // Browsers drop a __Host- cookie unless it is Secure, has path "/" and names no domain.
        self::assertTrue($params['secure']);
        self::assertSame('/', $params['path']);
        self::assertSame('', $params['domain']);
        self::assertTrue($params['httponly']);
        self::assertSame('Lax', $params['samesite']);
    }

    public function testTheCookieEndsWhenTheBrowserCloses(): void
    {
        self::assertSame(0, (new NativeSession(true))->cookieParams()['lifetime']);
    }

    public function testReadingWithoutACookieStartsNoSession(): void
    {
        self::assertSame(PHP_SESSION_NONE, session_status());
        self::assertArrayNotHasKey('fc', $_COOKIE);

        $session = new NativeSession(false);

        self::assertNull($session->get('anything'));
        $session->remove('anything');
        self::assertSame(PHP_SESSION_NONE, session_status());
    }
}
