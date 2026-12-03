<?php

declare(strict_types=1);

namespace FreeCountry\Account;

use FreeCountry\Database\Database;
use FreeCountry\Database\Row;
use FreeCountry\Support\Time;

/**
 * Invite codes. Sign-up is invite-only while the game is being built.
 *
 * A code is 12 random characters from Crockford's base 32 (no I, L, O or U, so nothing is
 * mistaken for a 1 or a 0), shown as XXXX-XXXX-XXXX: 60 random bits. Each works once and
 * expires 30 days after it is made. Only a hash of each code is stored.
 *
 * Typing is forgiving: capitals don't matter, spaces and dashes are ignored, and O, I and L
 * are read as 0, 1 and 1.
 */
final class InviteCodes
{
    public const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public const LENGTH = 12;

    public const NOTE_MAX = 100;

    public const STATUS_UNUSED = 'unused';
    public const STATUS_USED = 'used';
    public const STATUS_EXPIRED = 'expired';

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * A new random code, like "7KQ2-M9XD-3RTA".
     */
    public static function generate(): string
    {
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return implode('-', str_split($code, 4));
    }

    /**
     * The code as stored and compared: capitals, no separators, lookalike letters fixed.
     */
    public static function normalize(string $code): string
    {
        $code = strtoupper((string) preg_replace('/[\s-]+/', '', $code));

        return strtr($code, ['O' => '0', 'I' => '1', 'L' => '1']);
    }

    public static function hash(string $code): string
    {
        return hash('sha256', self::normalize($code));
    }

    /**
     * Make new codes and store their hashes. The codes are returned once, here, and never again.
     *
     * @return list<string>
     */
    public function create(int $count, string $note, \DateTimeInterface $now): array
    {
        if ($count < 1 || $count > 100) {
            throw new \InvalidArgumentException('Make 1 to 100 codes at a time.');
        }

        $note = trim($note);
        if (mb_strlen($note, 'UTF-8') > self::NOTE_MAX) {
            throw new \InvalidArgumentException(sprintf('Keep the note to %d characters.', self::NOTE_MAX));
        }

        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $code = self::generate();
            $this->db->execute(
                'INSERT INTO invite_codes (code_hash, hint, note, created_at, expires_at) VALUES (?, ?, ?, ?, ?)',
                [
                    self::hash($code),
                    substr(self::normalize($code), 0, 4),
                    $note,
                    Time::db($now),
                    Time::db(Time::plus($now, Rules::INVITE_LIFETIME_SECONDS)),
                ],
            );
            $codes[] = $code;
        }

        return $codes;
    }

    /**
     * Check a typed code. Returns the code's id if it can be used, or why not.
     *
     * @return array{id: int|null, problem: string|null}
     */
    public function check(string $code, \DateTimeInterface $now): array
    {
        $normalized = self::normalize($code);
        if ($normalized === '') {
            return ['id' => null, 'problem' => 'Enter your invite code.'];
        }

        $row = $this->db->fetchOne(
            'SELECT id, expires_at, used_at FROM invite_codes WHERE code_hash = ?',
            [self::hash($normalized)],
        );

        if ($row === null) {
            return ['id' => null, 'problem' => 'That code doesn\'t exist. Check it and try again.'];
        }

        if (($row['used_at'] ?? null) !== null) {
            return ['id' => null, 'problem' => 'That code has already been used.'];
        }

        if (Row::time($row, 'expires_at') <= $now) {
            return ['id' => null, 'problem' => 'That code has expired.'];
        }

        return ['id' => Row::int($row, 'id'), 'problem' => null];
    }

    /**
     * Spend a code on a new account. Runs inside the account's transaction.
     *
     * @return bool False if the code was used or expired in the meantime.
     */
    public function spend(int $id, int $playerId, \DateTimeInterface $now): bool
    {
        return $this->db->execute(
            'UPDATE invite_codes SET used_at = ?, used_by = ? WHERE id = ? AND used_at IS NULL AND expires_at > ?',
            [Time::db($now), $playerId, $id, Time::db($now)],
        ) === 1;
    }

    /**
     * Every code, newest first, with its status.
     *
     * @return list<array{id: int, hint: string, note: string, created_at: \DateTimeImmutable, expires_at: \DateTimeImmutable, used_at: \DateTimeImmutable|null, used_by: string|null, status: string}>
     */
    public function all(\DateTimeInterface $now): array
    {
        $rows = $this->db->fetchAll(
            'SELECT invite_codes.id, hint, note, invite_codes.created_at, expires_at, used_at, players.name AS used_by'
            . ' FROM invite_codes LEFT JOIN players ON players.id = invite_codes.used_by'
            . ' ORDER BY invite_codes.id DESC',
        );

        $codes = [];
        foreach ($rows as $row) {
            $usedAt = Row::nullableTime($row, 'used_at');
            $expiresAt = Row::time($row, 'expires_at');
            $codes[] = [
                'id' => Row::int($row, 'id'),
                'hint' => Row::string($row, 'hint'),
                'note' => Row::string($row, 'note'),
                'created_at' => Row::time($row, 'created_at'),
                'expires_at' => $expiresAt,
                'used_at' => $usedAt,
                'used_by' => Row::nullableString($row, 'used_by'),
                'status' => match (true) {
                    $usedAt !== null => self::STATUS_USED,
                    $expiresAt <= $now => self::STATUS_EXPIRED,
                    default => self::STATUS_UNUSED,
                },
            ];
        }

        return $codes;
    }
}
