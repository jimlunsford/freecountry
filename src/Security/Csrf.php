<?php

declare(strict_types=1);

namespace FreeCountry\Security;

/**
 * Cross-site request forgery (CSRF) protection.
 *
 * Each session holds one random secret. Every form carries a token made from it.
 * The app checks the token centrally on every POST, so no form can forget.
 *
 * Tokens are masked with fresh random bytes each time one is printed. Every token
 * on every page is different, but all of them check out against the same secret.
 * That stops the secret from leaking through compressed pages (the BREACH attack).
 */
final class Csrf
{
    /** Name of the hidden form field. */
    public const FIELD = '_csrf';

    /** Header that scripts can send instead of the form field. */
    public const HEADER = 'X-CSRF-Token';

    private const SESSION_KEY = 'csrf_secret';
    private const BYTES = 32;

    public function __construct(private readonly SessionStore $session)
    {
    }

    /**
     * A fresh token for one form. Starts the session if needed.
     */
    public function token(): string
    {
        $secret = $this->secret() ?? $this->rotate();
        $pad = random_bytes(self::BYTES);

        return bin2hex($pad . ($pad ^ $secret));
    }

    /**
     * The hidden input to put inside every <form method="post">.
     */
    public function field(): string
    {
        return sprintf('<input type="hidden" name="%s" value="%s">', self::FIELD, e($this->token()));
    }

    /**
     * Check a submitted token in constant time. Never starts a session.
     */
    public function isValid(mixed $submitted): bool
    {
        $secret = $this->secret();
        if ($secret === null || !is_string($submitted)) {
            return false;
        }

        if (preg_match('/\A[0-9a-f]{' . (4 * self::BYTES) . '}\z/', $submitted) !== 1) {
            return false;
        }

        $raw = (string) hex2bin($submitted);
        $pad = substr($raw, 0, self::BYTES);
        $masked = substr($raw, self::BYTES);

        return hash_equals($secret, $pad ^ $masked);
    }

    /**
     * Replace the secret, so every older token stops working. Call at login and logout.
     *
     * @return string The new raw secret.
     */
    public function rotate(): string
    {
        $secret = random_bytes(self::BYTES);
        $this->session->set(self::SESSION_KEY, bin2hex($secret));

        return $secret;
    }

    private function secret(): ?string
    {
        $hex = $this->session->get(self::SESSION_KEY);
        if (!is_string($hex) || preg_match('/\A[0-9a-f]{' . (2 * self::BYTES) . '}\z/', $hex) !== 1) {
            return null;
        }

        return (string) hex2bin($hex);
    }
}
