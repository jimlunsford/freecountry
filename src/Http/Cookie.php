<?php

declare(strict_types=1);

namespace FreeCountry\Http;

/**
 * One cookie to set or clear, written as a Set-Cookie header.
 *
 * Every cookie the game sets is HttpOnly (scripts can't read it), SameSite=Lax (not sent on
 * cross-site posts) and has path "/". Over HTTPS it is also Secure and carries the __Host-
 * prefix, which browsers lock to this exact host, so the dev site can never plant a cookie
 * for the live site.
 */
final class Cookie
{
    private const NAME = '/\A[A-Za-z0-9_-]+\z/';

    private const VALUE = '/\A[A-Za-z0-9._:-]*\z/';

    /**
     * @param int $maxAge Seconds the browser keeps it. 0 deletes it at once.
     */
    private function __construct(
        public readonly string $name,
        public readonly string $value,
        public readonly int $maxAge,
        public readonly bool $secure,
    ) {
        if (preg_match(self::NAME, $name) !== 1 && preg_match('/\A__Host-[A-Za-z0-9_-]+\z/', $name) !== 1) {
            throw new \InvalidArgumentException(sprintf('Bad cookie name "%s".', $name));
        }
        if (preg_match(self::VALUE, $value) !== 1) {
            throw new \InvalidArgumentException('Cookie values hold only letters, digits and . _ : -');
        }
        if ($maxAge < 0) {
            throw new \InvalidArgumentException('A cookie lifetime cannot be negative.');
        }
    }

    /**
     * The cookie's real name: "__Host-<base>" over HTTPS, "<base>" on plain http.
     */
    public static function nameFor(string $base, bool $secure): string
    {
        return $secure ? '__Host-' . $base : $base;
    }

    public static function set(string $base, string $value, int $maxAge, bool $secure): self
    {
        return new self(self::nameFor($base, $secure), $value, $maxAge, $secure);
    }

    public static function clear(string $base, bool $secure): self
    {
        return new self(self::nameFor($base, $secure), '', 0, $secure);
    }

    public function isClear(): bool
    {
        return $this->maxAge === 0;
    }

    public function header(): string
    {
        $parts = [
            $this->name . '=' . $this->value,
            'Path=/',
            'Max-Age=' . $this->maxAge,
        ];
        if ($this->secure) {
            $parts[] = 'Secure';
        }
        $parts[] = 'HttpOnly';
        $parts[] = 'SameSite=Lax';

        return implode('; ', $parts);
    }
}
