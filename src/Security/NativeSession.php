<?php

declare(strict_types=1);

namespace FreeCountry\Security;

/**
 * PHP's built-in session, with secure cookie settings.
 *
 * The session starts only when something is written, or when the browser already
 * has a session cookie. Visitors who never see a form get no cookie at all.
 *
 * Cookie: HttpOnly (scripts cannot read it), SameSite=Lax (not sent on cross-site posts),
 * and on HTTPS, Secure with the __Host- prefix (only this exact host can set it, so the
 * dev subdomain can never plant a cookie for the live site).
 */
final class NativeSession implements SessionStore
{
    public const NAME_SECURE = '__Host-fc';
    public const NAME_PLAIN = 'fc';

    public function __construct(private readonly bool $secure)
    {
    }

    public function name(): string
    {
        return $this->secure ? self::NAME_SECURE : self::NAME_PLAIN;
    }

    /**
     * The session cookie's settings. Browsers refuse a __Host- cookie unless it is
     * Secure, has path "/" and names no domain, so the secure settings keep all three.
     *
     * @return array{lifetime: int, path: string, domain: string, secure: bool, httponly: bool, samesite: 'Lax'|'Strict'|'None'}
     */
    public function cookieParams(): array
    {
        return [
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $this->secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }

    public function get(string $key): mixed
    {
        if (!$this->resume()) {
            return null;
        }

        return $_SESSION[$key] ?? null;
    }

    public function set(string $key, mixed $value): void
    {
        $this->start();
        $_SESSION[$key] = $value;
    }

    public function remove(string $key): void
    {
        if ($this->resume()) {
            unset($_SESSION[$key]);
        }
    }

    /**
     * Issue a new session ID and drop the old one. Call this at login.
     */
    public function regenerate(): void
    {
        $this->start();
        session_regenerate_id(true);
    }

    public function clear(): void
    {
        if ($this->resume()) {
            $_SESSION = [];
        }
    }

    /**
     * Start the session only if the browser sent a session cookie.
     */
    private function resume(): bool
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return true;
        }

        if (!isset($_COOKIE[$this->name()])) {
            return false;
        }

        $this->start();

        return true;
    }

    private function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        session_name($this->name());
        session_set_cookie_params($this->cookieParams());

        $started = session_start([
            'use_strict_mode' => true,
            'use_only_cookies' => true,
            'use_trans_sid' => false,
            'cookie_httponly' => true,
            'lazy_write' => true,
            // The app sets its own Cache-Control header on every response.
            'cache_limiter' => '',
        ]);

        if (!$started) {
            throw new \RuntimeException('Could not start the session.');
        }
    }
}
