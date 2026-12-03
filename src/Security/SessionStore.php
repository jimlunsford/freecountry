<?php

declare(strict_types=1);

namespace FreeCountry\Security;

/**
 * Somewhere to keep per-player values between requests.
 *
 * NativeSession uses PHP sessions. Tests use a simple in-memory array.
 */
interface SessionStore
{
    public function get(string $key): mixed;

    public function set(string $key, mixed $value): void;

    public function remove(string $key): void;

    /**
     * Issue a new session ID and drop the old one, keeping the data. Call at login.
     */
    public function regenerate(): void;

    /**
     * Forget everything in the session. Call at logout.
     */
    public function clear(): void;
}
