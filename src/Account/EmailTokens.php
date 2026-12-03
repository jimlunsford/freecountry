<?php

declare(strict_types=1);

namespace FreeCountry\Account;

use FreeCountry\Database\Database;
use FreeCountry\Support\Time;

/**
 * Single-use links sent by email: verification links and password reset links.
 *
 * A token is 32 random bytes, written as 64 hex characters. Only its SHA-256 hash is stored,
 * so a copy of the database can't use one. A token works once: using it deletes it.
 * Issuing a new one deletes the player's older ones of the same kind, so only the newest
 * email works.
 */
final class EmailTokens
{
    /** Which table each kind lives in. Table names never come from input. */
    private const TABLES = [
        'verify' => 'verification_tokens',
        'reset' => 'password_reset_tokens',
    ];

    private const LIFETIMES = [
        'verify' => Rules::VERIFY_LIFETIME_SECONDS,
        'reset' => Rules::RESET_LIFETIME_SECONDS,
    ];

    public const TOKEN = '/\A[0-9a-f]{64}\z/';

    private readonly string $table;

    private readonly int $lifetime;

    /**
     * @param 'verify'|'reset' $kind
     */
    public function __construct(private readonly Database $db, string $kind)
    {
        $this->table = self::TABLES[$kind];
        $this->lifetime = self::LIFETIMES[$kind];
    }

    public static function verification(Database $db): self
    {
        return new self($db, 'verify');
    }

    public static function reset(Database $db): self
    {
        return new self($db, 'reset');
    }

    /**
     * A new token for the player. Older ones of this kind stop working.
     */
    public function issue(int $playerId, \DateTimeInterface $now): string
    {
        $token = bin2hex(random_bytes(32));

        $this->db->execute('DELETE FROM ' . $this->table . ' WHERE player_id = ? OR expires_at <= ?', [$playerId, Time::db($now)]);
        $this->db->execute(
            'INSERT INTO ' . $this->table . ' (player_id, token_hash, created_at, expires_at) VALUES (?, ?, ?, ?)',
            [$playerId, hash('sha256', $token), Time::db($now), Time::db(Time::plus($now, $this->lifetime))],
        );

        return $token;
    }

    /**
     * The player a token belongs to, if it is still good. Does not use it up.
     */
    public function peek(string $token, \DateTimeInterface $now): ?int
    {
        if (preg_match(self::TOKEN, $token) !== 1) {
            return null;
        }

        $playerId = $this->db->fetchValue(
            'SELECT player_id FROM ' . $this->table . ' WHERE token_hash = ? AND expires_at > ?',
            [hash('sha256', $token), Time::db($now)],
        );

        return is_int($playerId) || (is_string($playerId) && ctype_digit($playerId)) ? (int) $playerId : null;
    }

    /**
     * Use a token up. Returns its player if it was still good, or null if it had expired,
     * was used already or never existed. Two clicks at once can't both win: only the request
     * that deletes the row gets the player.
     */
    public function consume(string $token, \DateTimeInterface $now): ?int
    {
        $playerId = $this->peek($token, $now);
        if ($playerId === null) {
            return null;
        }

        $deleted = $this->db->execute('DELETE FROM ' . $this->table . ' WHERE token_hash = ?', [hash('sha256', $token)]);

        return $deleted === 1 ? $playerId : null;
    }

    /**
     * Delete every token of this kind for the player.
     */
    public function revokeAll(int $playerId): void
    {
        $this->db->execute('DELETE FROM ' . $this->table . ' WHERE player_id = ?', [$playerId]);
    }
}
