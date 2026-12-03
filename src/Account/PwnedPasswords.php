<?php

declare(strict_types=1);

namespace FreeCountry\Account;

use FreeCountry\Http\HttpClient;
use FreeCountry\Http\HttpException;

/**
 * Checks a password against Have I Been Pwned's Pwned Passwords, by k-anonymity.
 *
 * Only the first five characters of the password's SHA-1 hash leave the server. The API
 * answers with every breached hash that starts with them, and the match is made here.
 * The request asks for padding, so the size of the answer gives nothing away either.
 * https://haveibeenpwned.com/API/v3#PwnedPasswords
 */
final class PwnedPasswords
{
    public const RANGE_URL = 'https://api.pwnedpasswords.com/range/';

    private const TIMEOUT_SECONDS = 3;

    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * True if the password is in a known breach, false if not.
     *
     * @throws HttpException When the API can't be reached or answers with an error.
     */
    public function isBreached(string $password): bool
    {
        $hash = strtoupper(sha1($password));
        $prefix = substr($hash, 0, 5);
        $suffix = substr($hash, 5);

        $response = $this->http->get(self::RANGE_URL . $prefix, [
            'Add-Padding: true',
            'User-Agent: FreeCountry-password-check',
        ], self::TIMEOUT_SECONDS);

        if ($response['status'] !== 200) {
            throw new HttpException(sprintf('Pwned Passwords answered %d.', $response['status']));
        }

        $lines = preg_split('/\r?\n/', $response['body']);
        foreach ($lines === false ? [] : $lines as $line) {
            $parts = explode(':', trim($line), 2);
            if (count($parts) === 2 && hash_equals($suffix, strtoupper($parts[0]))) {
                // Padding lines carry a count of 0. They are not real breaches.
                return (int) $parts[1] > 0;
            }
        }

        return false;
    }
}
