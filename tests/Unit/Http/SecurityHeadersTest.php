<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Http;

use FreeCountry\Http\Response;
use FreeCountry\Http\SecurityHeaders;
use PHPUnit\Framework\TestCase;

final class SecurityHeadersTest extends TestCase
{
    public function testThePolicyAllowsOnlyTheSitesOwnFiles(): void
    {
        $csp = SecurityHeaders::CONTENT_SECURITY_POLICY;

        foreach ([
            "default-src 'none'",
            "script-src 'self'",
            "style-src 'self'",
            "img-src 'self'",
            "font-src 'self'",
            "form-action 'self'",
            "base-uri 'none'",
            "frame-ancestors 'none'",
        ] as $directive) {
            self::assertStringContainsString($directive, $csp);
        }
    }

    public function testThePolicyHasNoLoopholes(): void
    {
        $csp = SecurityHeaders::CONTENT_SECURITY_POLICY;

        foreach (["'unsafe-inline'", "'unsafe-eval'", 'data:', 'http:', 'https:', '*'] as $loophole) {
            self::assertStringNotContainsString($loophole, $csp);
        }
    }

    public function testApplyAddsEveryHeader(): void
    {
        $response = SecurityHeaders::apply(Response::html('ok'));

        self::assertSame(SecurityHeaders::CONTENT_SECURITY_POLICY, $response->header('Content-Security-Policy'));
        self::assertSame('nosniff', $response->header('X-Content-Type-Options'));
        self::assertSame('same-origin', $response->header('Referrer-Policy'));
        self::assertSame('DENY', $response->header('X-Frame-Options'));
    }
}
