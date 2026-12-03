<?php

declare(strict_types=1);

namespace FreeCountry\Account;

use FreeCountry\Database\Database;
use FreeCountry\Database\Row;
use FreeCountry\Support\Network;
use FreeCountry\Support\Time;

/**
 * The login throttle: growing delays, never a hard lockout.
 *
 * Failures are counted per account from one network, and per network across all accounts,
 * over a one-hour window. Past the free failures, each further attempt must wait a delay that
 * doubles with every failure: 1 second, 2, 4 and so on, up to 15 minutes. A login refused for
 * waiting checks no password and is not counted.
 *
 * "Per account" means per account from that network. Nothing ever slows an account down by
 * itself, so failures from one network never keep the real player out from another.
 * A success clears that account's failures from that network, never the network's own count.
 *
 * Emails and networks are stored only as SHA-256 hashes, and attempts are kept for a day.
 *
 * The policy and evaluate() are borrowed from Bonumark Stream 0.8.7,
 * _bonumark_stream/app/auth.php: bms_login_throttle_policy(), bms_login_throttle_delay() and
 * bms_login_throttle_evaluate(). The numbers are in Rules.
 */
final class LoginThrottle
{
    private const KEEP_SECONDS = 86400;

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * How long this network must wait before it may try this email again. 0 means go ahead.
     */
    public function waitSeconds(string $email, string $ip, \DateTimeInterface $now): int
    {
        $rows = $this->db->fetchAll(
            'SELECT email_hash, success, attempted_at FROM login_attempts'
            . ' WHERE network_hash = ? AND attempted_at > ? ORDER BY attempted_at ASC, id ASC',
            [self::networkHash($ip), Time::db(Time::plus($now, -Rules::LOGIN_WINDOW_SECONDS))],
        );

        $attempts = [];
        foreach ($rows as $row) {
            $attempts[] = [
                'email' => Row::string($row, 'email_hash'),
                'success' => Row::int($row, 'success') === 1,
                'time' => Row::time($row, 'attempted_at')->getTimestamp(),
            ];
        }

        return self::evaluate($attempts, self::emailHash($email), $now->getTimestamp());
    }

    public function record(string $email, string $ip, bool $success, \DateTimeInterface $now): void
    {
        $this->db->execute('DELETE FROM login_attempts WHERE attempted_at < ?', [Time::db(Time::plus($now, -self::KEEP_SECONDS))]);
        $this->db->execute(
            'INSERT INTO login_attempts (email_hash, network_hash, success, attempted_at) VALUES (?, ?, ?, ?)',
            [self::emailHash($email), self::networkHash($ip), $success, Time::db($now)],
        );
    }

    /**
     * The delay after $failures failures, when $free are allowed for nothing.
     */
    public static function delay(int $failures, int $free): int
    {
        if ($failures < $free) {
            return 0;
        }

        $steps = min(30, $failures - $free);

        return (int) min(Rules::LOGIN_MAX_DELAY_SECONDS, Rules::LOGIN_BASE_DELAY_SECONDS * (2 ** $steps));
    }

    /**
     * Seconds left to wait, from one network's attempts in the window, in the order made.
     *
     * @param list<array{email: string, success: bool, time: int}> $attempts
     */
    public static function evaluate(array $attempts, string $email, int $now): int
    {
        $cutoff = $now - Rules::LOGIN_WINDOW_SECONDS;
        $pairFailures = 0;
        $pairLast = 0;
        $networkFailures = 0;
        $networkLast = 0;

        foreach ($attempts as $attempt) {
            if ($attempt['time'] <= $cutoff) {
                continue;
            }
            if (!$attempt['success']) {
                $networkFailures++;
                $networkLast = max($networkLast, $attempt['time']);
            }
            if ($attempt['email'] === $email) {
                if ($attempt['success']) {
                    $pairFailures = 0;
                    $pairLast = 0;
                } else {
                    $pairFailures++;
                    $pairLast = max($pairLast, $attempt['time']);
                }
            }
        }

        $wait = 0;
        foreach ([
            [$pairFailures, $pairLast, Rules::LOGIN_PAIR_FREE_FAILURES],
            [$networkFailures, $networkLast, Rules::LOGIN_NETWORK_FREE_FAILURES],
        ] as [$failures, $last, $free]) {
            $delay = self::delay($failures, $free);
            $elapsed = $now - $last;
            if ($delay > 0 && $elapsed < $delay) {
                $wait = max($wait, $delay - $elapsed);
            }
        }

        return $wait;
    }

    /**
     * Delete every login attempt made with this email, from any network. Returns how many rows went.
     */
    public function forget(string $email): int
    {
        return $this->db->execute('DELETE FROM login_attempts WHERE email_hash = ?', [self::emailHash($email)]);
    }

    public static function emailHash(string $email): string
    {
        return hash('sha256', 'email|' . EmailAddress::key($email));
    }

    public static function networkHash(string $ip): string
    {
        return hash('sha256', 'network|' . Network::key($ip));
    }
}
