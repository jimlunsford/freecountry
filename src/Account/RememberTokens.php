<?php

declare(strict_types=1);

namespace FreeCountry\Account;

use FreeCountry\Database\Database;
use FreeCountry\Database\Row;
use FreeCountry\Support\Time;

/**
 * Remember-me tokens: a device stays logged in for 30 days after its last visit.
 *
 * The cookie holds "selector:validator". The selector (12 random bytes) finds the row; the
 * validator (32 random bytes) proves the cookie is real. Only a SHA-256 hash of the validator
 * is stored, and it is compared in constant time.
 *
 * Every use replaces the token with a new one. The old row stays, marked as replaced, until it
 * expires. If a replaced token comes back later than the short grace period, it was copied:
 * every token for that player ends, and the caller ends every session too.
 */
final class RememberTokens
{
    private const VALUE = '/\A([0-9a-f]{24}):([0-9a-f]{64})\z/';

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * A new token for a device. Returns the cookie value.
     */
    public function issue(int $playerId, \DateTimeInterface $now): string
    {
        $this->db->execute('DELETE FROM remember_tokens WHERE expires_at <= ?', [Time::db($now)]);

        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        $this->db->execute(
            'INSERT INTO remember_tokens (player_id, selector, validator_hash, created_at, expires_at) VALUES (?, ?, ?, ?, ?)',
            [
                $playerId,
                $selector,
                hash('sha256', $validator),
                Time::db($now),
                Time::db(Time::plus($now, Rules::REMEMBER_LIFETIME_SECONDS)),
            ],
        );

        return $selector . ':' . $validator;
    }

    /**
     * Present a token from a cookie. A good token is replaced, and the result carries the new
     * cookie value. A stolen token ends every token for its player.
     */
    public function use(string $value, \DateTimeInterface $now): RememberResult
    {
        if (preg_match(self::VALUE, $value, $parts) !== 1) {
            return RememberResult::invalid();
        }

        $row = $this->db->fetchOne(
            'SELECT id, player_id, validator_hash, expires_at, replaced_at FROM remember_tokens WHERE selector = ?',
            [$parts[1]],
        );
        if ($row === null || !hash_equals(Row::string($row, 'validator_hash'), hash('sha256', $parts[2]))) {
            return RememberResult::invalid();
        }

        $id = Row::int($row, 'id');
        $playerId = Row::int($row, 'player_id');

        if (Row::time($row, 'expires_at') <= $now) {
            $this->db->execute('DELETE FROM remember_tokens WHERE id = ?', [$id]);

            return RememberResult::invalid();
        }

        $replacedAt = Row::nullableTime($row, 'replaced_at');
        if ($replacedAt !== null) {
            $replacedFor = $now->getTimestamp() - $replacedAt->getTimestamp();
            if ($replacedFor <= Rules::REMEMBER_GRACE_SECONDS) {
                return RememberResult::grace($playerId);
            }

            $this->revokeAll($playerId);

            return RememberResult::stolen($playerId);
        }

        // Only one request can mark the row replaced. A second one at the same moment gets grace.
        $marked = $this->db->execute(
            'UPDATE remember_tokens SET replaced_at = ? WHERE id = ? AND replaced_at IS NULL',
            [Time::db($now), $id],
        );
        if ($marked !== 1) {
            return RememberResult::grace($playerId);
        }

        return RememberResult::valid($playerId, $this->issue($playerId, $now));
    }

    /**
     * End one device's token, at logout. Only the token's own player can end it.
     */
    public function revoke(string $value, int $playerId): void
    {
        if (preg_match(self::VALUE, $value, $parts) === 1) {
            $this->db->execute('DELETE FROM remember_tokens WHERE selector = ? AND player_id = ?', [$parts[1], $playerId]);
        }
    }

    /**
     * End every token the player has, on every device.
     */
    public function revokeAll(int $playerId): void
    {
        $this->db->execute('DELETE FROM remember_tokens WHERE player_id = ?', [$playerId]);
    }
}
