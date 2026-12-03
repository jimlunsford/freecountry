<?php

declare(strict_types=1);

namespace FreeCountry\Account;

/**
 * The local list of common passwords. resources/common-passwords/README.md says where it comes from.
 *
 * The file holds hashes, not the passwords: the first 16 hex characters of the SHA-256 of each
 * lowercased password, one per line. So the public repo carries no readable list, and a lookup
 * hashes the candidate the same way.
 *
 * A password counts as common when, ignoring capitals, it is:
 * - on the list;
 * - a word from the list with only digits and symbols added before or after ("dragon2024!!");
 * - or one short piece repeated ("abcabcabcabc", "aaaaaaaaaaaa").
 */
final class CommonPasswords
{
    private const HASH_LENGTH = 16;

    /** A repeated piece this short or shorter is too simple, whether or not it is on the list. */
    private const SHORT_PIECE = 3;

    /** @var array<string, true>|null */
    private ?array $hashes = null;

    public function __construct(private readonly string $file)
    {
    }

    public static function hash(string $password): string
    {
        return substr(hash('sha256', mb_strtolower($password, 'UTF-8')), 0, self::HASH_LENGTH);
    }

    public function isCommon(string $password): bool
    {
        $lower = mb_strtolower($password, 'UTF-8');

        if ($this->listed($lower)) {
            return true;
        }

        // A listed word dressed up with digits and symbols at either end.
        $core = (string) preg_replace('/\A[^\p{L}]+|[^\p{L}]+\z/u', '', $lower);
        if ($core !== '' && $core !== $lower && $this->listed($core)) {
            return true;
        }

        // One piece over and over.
        if (preg_match('/\A(.+?)\1+\z/us', $lower, $match) === 1) {
            return mb_strlen($match[1], 'UTF-8') <= self::SHORT_PIECE || $this->listed($match[1]);
        }

        return false;
    }

    private function listed(string $lower): bool
    {
        return isset($this->hashes()[self::hash($lower)]);
    }

    /**
     * @return array<string, true>
     */
    private function hashes(): array
    {
        if ($this->hashes === null) {
            $lines = file($this->file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines === false) {
                throw new \RuntimeException(sprintf('Could not read the common password list: %s', $this->file));
            }
            $this->hashes = array_fill_keys($lines, true);
        }

        return $this->hashes;
    }
}
