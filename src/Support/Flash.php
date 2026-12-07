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

    /** Results are kept under this prefix and their name. */
    private const RESULT = 'flash_result.';

    /** Text is kept under this prefix and its name. */
    private const TEXT = 'flash_text.';

    public function __construct(private readonly SessionStore $session)
    {
    }

    public function set(string $kind, string $text): void
    {
        $this->session->set(self::KEY, ['kind' => $kind, 'text' => $text]);
    }

    /**
     * True when a notice is waiting: the page a form sent the player to hasn't shown yet.
     */
    public function hasNotice(): bool
    {
        return $this->session->get(self::KEY) !== null;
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

    /**
     * Numbers carried to the next page, like what the heal that just happened did. Separate from
     * the notice, so a notice set later doesn't replace them.
     *
     * @param array<string, int> $values
     */
    public function setResult(string $name, array $values): void
    {
        $this->session->set(self::RESULT . $name, $values);
    }

    /**
     * True when the result with this name is waiting.
     */
    public function hasResult(string $name): bool
    {
        return $this->session->get(self::RESULT . $name) !== null;
    }

    /**
     * The waiting result with this name, once. Reading it removes it.
     *
     * @return array<string, int>|null
     */
    public function takeResult(string $name): ?array
    {
        $values = $this->session->get(self::RESULT . $name);
        if ($values === null) {
            return null;
        }

        $this->session->remove(self::RESULT . $name);
        if (!is_array($values)) {
            return null;
        }

        $result = [];
        foreach ($values as $key => $value) {
            if (!is_string($key) || !is_int($value)) {
                return null;
            }
            $result[$key] = $value;
        }

        return $result;
    }

    /**
     * Text carried to the next page, like a refused post kept in its box so nothing typed is lost.
     */
    public function setText(string $name, string $text): void
    {
        $this->session->set(self::TEXT . $name, $text);
    }

    /**
     * The waiting text with this name, once. Reading it removes it.
     */
    public function takeText(string $name): ?string
    {
        $text = $this->session->get(self::TEXT . $name);
        if ($text === null) {
            return null;
        }

        $this->session->remove(self::TEXT . $name);

        return is_string($text) ? $text : null;
    }
}
