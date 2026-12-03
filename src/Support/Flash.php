<?php

declare(strict_types=1);

namespace FreeCountry\Support;

use FreeCountry\Security\SessionStore;

/**
 * A one-time notice carried to the next page, like "Your email is confirmed."
 */
final class Flash
{
    public const DONE = 'done';
    public const INFO = 'info';
    public const ALERT = 'alert';

    private const KEY = 'flash';

    public function __construct(private readonly SessionStore $session)
    {
    }

    public function set(string $kind, string $text): void
    {
        $this->session->set(self::KEY, ['kind' => $kind, 'text' => $text]);
    }

    /**
     * The waiting notice, once. Reading it removes it.
     *
     * @return array{kind: string, text: string}|null
     */
    public function take(): ?array
    {
        $flash = $this->session->get(self::KEY);
        if ($flash === null) {
            return null;
        }

        $this->session->remove(self::KEY);
        if (!is_array($flash) || !is_string($flash['kind'] ?? null) || !is_string($flash['text'] ?? null)) {
            return null;
        }

        return ['kind' => $flash['kind'], 'text' => $flash['text']];
    }
}
