<?php

declare(strict_types=1);

namespace FreeCountry\Http;

/**
 * Security headers sent with every page the app renders.
 *
 * The Content-Security-Policy allows only this site's own scripts, styles, fonts and images.
 * That means no inline <script> blocks, no inline style="" attributes and no outside servers.
 * Static files are served by the web server, so its config must send the same policy for them.
 */
final class SecurityHeaders
{
    public const CONTENT_SECURITY_POLICY = "default-src 'none'; "
        . "script-src 'self'; "
        . "style-src 'self'; "
        . "img-src 'self'; "
        . "font-src 'self'; "
        . "connect-src 'self'; "
        . "manifest-src 'self'; "
        . "form-action 'self'; "
        . "base-uri 'none'; "
        . "frame-ancestors 'none'";

    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        return [
            'Content-Security-Policy' => self::CONTENT_SECURITY_POLICY,
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
            // Older browsers ignore frame-ancestors, so say it twice.
            'X-Frame-Options' => 'DENY',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
        ];
    }

    public static function apply(Response $response): Response
    {
        foreach (self::all() as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }
}
