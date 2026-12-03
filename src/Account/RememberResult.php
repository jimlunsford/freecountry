<?php

declare(strict_types=1);

namespace FreeCountry\Account;

/**
 * What came of presenting a remember-me token.
 */
final class RememberResult
{
    /** The token was good. It has been replaced by $newValue. */
    public const VALID = 'valid';

    /** The token was replaced moments ago, by a page opened at the same time. Let it in, unchanged. */
    public const GRACE = 'grace';

    /** The token was replaced a while ago and came back: someone copied it. */
    public const STOLEN = 'stolen';

    /** Unknown, expired or malformed. */
    public const INVALID = 'invalid';

    private function __construct(
        public readonly string $status,
        public readonly ?int $playerId = null,
        public readonly ?string $newValue = null,
    ) {
    }

    public static function valid(int $playerId, string $newValue): self
    {
        return new self(self::VALID, $playerId, $newValue);
    }

    public static function grace(int $playerId): self
    {
        return new self(self::GRACE, $playerId);
    }

    public static function stolen(int $playerId): self
    {
        return new self(self::STOLEN, $playerId);
    }

    public static function invalid(): self
    {
        return new self(self::INVALID);
    }
}
