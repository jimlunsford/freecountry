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
}
