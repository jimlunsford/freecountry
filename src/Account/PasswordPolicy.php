<?php

declare(strict_types=1);

namespace FreeCountry\Account;

use FreeCountry\Http\HttpException;
use FreeCountry\Support\Logger;

/**
 * The password rules, for sign-up and reset alike:
 * - at least 12 characters, any characters at all, spaces included;
 * - no rules about mixing letters, digits and symbols;
 * - not a common password (the local list);
 * - not a password found in a known breach (Pwned Passwords).
 *
 * If Pwned Passwords can't be reached, the local list alone decides, and the log says so.
 */
final class PasswordPolicy
{
    public function __construct(
        private readonly CommonPasswords $common,
        private readonly PwnedPasswords $pwned,
        private readonly Logger $logger,
    ) {
    }

    /**
     * Why a password won't do, or null if it is fine.
     *
     * @param string $email The player's email, which can't be the password.
     */
    public function problem(string $password, string $email = ''): ?string
    {
        if (preg_match('//u', $password) !== 1) {
            return 'That password has characters we can\'t read. Type it again.';
        }

        $length = mb_strlen($password, 'UTF-8');
        if ($length < Rules::PASSWORD_MIN) {
            return sprintf('Use at least %d characters. A few words with spaces between them works well.', Rules::PASSWORD_MIN);
        }

        if ($length > Rules::PASSWORD_MAX) {
            return sprintf('Use %d characters or fewer.', Rules::PASSWORD_MAX);
        }

        if ($email !== '' && EmailAddress::key($password) === EmailAddress::key($email)) {
            return 'Your password can\'t be your email address.';
        }

        if ($this->common->isCommon($password)) {
            return 'That password is too common. Pick something harder to guess.';
        }

        try {
            if ($this->pwned->isBreached($password)) {
                return 'That password has shown up in a data breach, so attackers try it first. Pick another.';
            }
        } catch (HttpException $exception) {
            $this->logger->warning('Pwned Passwords could not be reached. Checked the local list only.', [
                'reason' => $exception->getMessage(),
            ]);
        }

        return null;
    }

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID, Rules::HASH_OPTIONS);
    }

    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_ARGON2ID, Rules::HASH_OPTIONS);
    }
}
