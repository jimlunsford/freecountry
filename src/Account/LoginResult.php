<?php

declare(strict_types=1);

namespace FreeCountry\Account;

/**
 * What came of a login attempt.
 */
final class LoginResult
{
    /** Email and password match a verified account. */
    public const OK = 'ok';

    /** Email and password match, but the email isn't confirmed yet. */
    public const UNVERIFIED = 'unverified';

    /** No match. The message never says which part was wrong. */
    public const FAILED = 'failed';

    /** Too many failures from this network. $waitSeconds says how long to wait. */
    public const WAIT = 'wait';

    private function __construct(
        public readonly string $status,
        public readonly ?Player $player = null,
        public readonly int $waitSeconds = 0,
    ) {
    }

    public static function ok(Player $player): self
    {
        return new self(self::OK, $player);
    }

    public static function unverified(Player $player): self
    {
        return new self(self::UNVERIFIED, $player);
    }

    public static function failed(): self
    {
        return new self(self::FAILED);
    }

    public static function wait(int $seconds): self
    {
        return new self(self::WAIT, null, $seconds);
    }
}
