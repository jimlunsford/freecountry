<?php

declare(strict_types=1);

namespace FreeCountry\Account;

use FreeCountry\Database\Database;
use FreeCountry\Database\Row;
use FreeCountry\Support\Time;

/**
 * The players table.
 */
final class Players
{
    public function __construct(private readonly Database $db)
    {
    }

    public function find(int $id): ?Player
    {
        $row = $this->db->fetchOne('SELECT * FROM players WHERE id = ?', [$id]);

        return $row === null ? null : Player::fromRow($row);
    }

    /**
     * Players' names by id, in name order, up to a number of them. For the dev tools' pickers.
     *
     * @return array<int, string>
     */
    public function names(int $most): array
    {
        $names = [];
        foreach ($this->db->fetchAll('SELECT id, name FROM players ORDER BY name LIMIT ?', [$most]) as $row) {
            $names[Row::int($row, 'id')] = Row::string($row, 'name');
        }

        return $names;
    }

    public function findByEmail(string $email): ?Player
    {
        $row = $this->db->fetchOne('SELECT * FROM players WHERE email_key = ?', [EmailAddress::key($email)]);

        return $row === null ? null : Player::fromRow($row);
    }

    /**
     * @phpstan-impure It reads the database, so the answer can change between calls.
     */
    public function emailTaken(string $email): bool
    {
        return $this->db->fetchValue('SELECT 1 FROM players WHERE email_key = ?', [EmailAddress::key($email)]) !== null;
    }

    /**
     * @phpstan-impure It reads the database, so the answer can change between calls.
     */
    public function nameTaken(string $name): bool
    {
        return $this->db->fetchValue('SELECT 1 FROM players WHERE name_key = ?', [PlayerName::key($name)]) !== null;
    }

    /**
     * Add a player. The email is not verified yet, so the account can't log in.
     *
     * @return int The new player's id.
     */
    public function create(
        string $email,
        string $passwordHash,
        string $name,
        int $birthMonth,
        int $birthYear,
        Background $background,
        \DateTimeInterface $now,
    ): int {
        $this->db->execute(
            'INSERT INTO players (email, email_key, password_hash, password_changed_at, name, name_key,'
            . ' birth_month, birth_year, background, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                EmailAddress::clean($email),
                EmailAddress::key($email),
                $passwordHash,
                Time::db($now),
                PlayerName::clean($name),
                PlayerName::key($name),
                $birthMonth,
                $birthYear,
                $background->value,
                Time::db($now),
            ],
        );

        return $this->db->lastInsertId();
    }

    public function markVerified(int $id, \DateTimeInterface $now): void
    {
        $this->db->execute(
            'UPDATE players SET email_verified_at = COALESCE(email_verified_at, ?) WHERE id = ?',
            [Time::db($now), $id],
        );
    }

    /**
     * Store a new password hash and end every session the player has.
     */
    public function setPasswordHash(int $id, string $hash, \DateTimeInterface $now): void
    {
        $this->db->execute(
            'UPDATE players SET password_hash = ?, password_changed_at = ?, session_epoch = session_epoch + 1 WHERE id = ?',
            [$hash, Time::db($now), $id],
        );
    }

    /**
     * Swap in a fresh hash of the same password, when the hashing settings changed.
     * Sessions carry on.
     */
    public function rehash(int $id, string $hash): void
    {
        $this->db->execute('UPDATE players SET password_hash = ? WHERE id = ?', [$hash, $id]);
    }

    /**
     * End every session the player has. Each session remembers the epoch it started in.
     */
    public function endSessions(int $id): void
    {
        $this->db->execute('UPDATE players SET session_epoch = session_epoch + 1 WHERE id = ?', [$id]);
    }

    public function recordLogin(int $id, string $ip, \DateTimeInterface $now): void
    {
        $this->db->execute(
            'UPDATE players SET last_login_at = ?, last_login_ip = ? WHERE id = ?',
            [Time::db($now), $ip === '' ? null : substr($ip, 0, 45), $id],
        );
    }

    /**
     * @return bool False if no player has that email.
     */
    public function setAdmin(string $email, bool $admin): bool
    {
        $player = $this->findByEmail($email);
        if ($player === null) {
            return false;
        }

        $this->db->execute('UPDATE players SET is_admin = ? WHERE id = ?', [$admin, $player->id]);

        return true;
    }
}
