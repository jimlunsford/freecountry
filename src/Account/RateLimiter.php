<?php

declare(strict_types=1);

namespace FreeCountry\Account;

use FreeCountry\Database\Database;
use FreeCountry\Support\Time;

/**
 * Counts limited actions, like sending a verification or reset email, in a sliding window.
 *
 * Each action is one row: a scope (what was done) and a hash of the subject (who did it, or
 * to which address). Rows older than two days are deleted.
 */
final class RateLimiter
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * True if the subject already did this $limit[0] times in the last $limit[1] seconds.
     *
     * @param array{int, int} $limit
     */
    public function reached(string $scope, string $subject, array $limit, \DateTimeInterface $now): bool
    {
        [$most, $seconds] = $limit;

        $count = $this->db->fetchValue(
            'SELECT COUNT(*) FROM rate_limits WHERE scope = ? AND subject_hash = ? AND created_at > ?',
            [$scope, self::hash($subject), Time::db(Time::plus($now, -$seconds))],
        );

        if (!is_int($count)) {
            throw new \UnexpectedValueException('Counting rate limit rows did not return a number.');
        }

        return $count >= $most;
    }

    public function hit(string $scope, string $subject, \DateTimeInterface $now): void
    {
        $this->db->execute('DELETE FROM rate_limits WHERE created_at < ?', [Time::db(Time::plus($now, -Rules::RATE_LIMIT_KEEP_SECONDS))]);
        $this->db->execute(
            'INSERT INTO rate_limits (scope, subject_hash, created_at) VALUES (?, ?, ?)',
            [$scope, self::hash($subject), Time::db($now)],
        );
    }

    /**
     * Delete every count for this subject in this scope. Returns how many rows went.
     */
    public function forget(string $scope, string $subject): int
    {
        return $this->db->execute(
            'DELETE FROM rate_limits WHERE scope = ? AND subject_hash = ?',
            [$scope, self::hash($subject)],
        );
    }

    private static function hash(string $subject): string
    {
        return hash('sha256', $subject);
    }
}
