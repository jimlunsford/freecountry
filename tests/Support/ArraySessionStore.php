<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Support;

use FreeCountry\Security\SessionStore;

/**
 * A session that lives in an array, so tests never touch PHP's real session.
 */
final class ArraySessionStore implements SessionStore
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(public array $data = [])
    {
    }

    public function get(string $key): mixed
    {
        return $this->data[$key] ?? null;
    }

    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($this->data[$key]);
    }
}
