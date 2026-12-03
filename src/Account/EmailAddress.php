<?php

declare(strict_types=1);

namespace FreeCountry\Account;

/**
 * Email addresses: checking them and comparing them without regard to capitals.
 */
final class EmailAddress
{
    /** The longest address the email standards allow. */
    public const MAX = 254;

    /**
     * The address as typed, with spaces trimmed from the ends.
     */
    public static function clean(string $email): string
    {
        return trim($email);
    }

    /**
     * The form two addresses are compared in: trimmed and lowercased.
     */
    public static function key(string $email): string
    {
        return mb_strtolower(self::clean($email), 'UTF-8');
    }

    /**
     * Why an address won't do, or null if it is fine.
     */
    public static function problem(string $email): ?string
    {
        $email = self::clean($email);

        if ($email === '') {
            return 'Enter your email address.';
        }

        if (strlen($email) > self::MAX || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return 'That does not look like an email address. Check it and try again.';
        }

        return null;
    }
}
