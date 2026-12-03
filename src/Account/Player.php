<?php

declare(strict_types=1);

namespace FreeCountry\Account;

use FreeCountry\Database\Row;

/**
 * One player's account, as read from the database.
 */
final class Player
{
    public function __construct(
        public readonly int $id,
        public readonly string $email,
        public readonly string $name,
        public readonly Background $background,
        public readonly int $birthMonth,
        public readonly int $birthYear,
        public readonly bool $emailVerified,
        public readonly bool $isAdmin,
        public readonly int $sessionEpoch,
        public readonly string $passwordHash,
    ) {
    }

    /**
     * @param array<string, mixed> $row A row from the players table.
     */
    public static function fromRow(array $row): self
    {
        return new self(
            Row::int($row, 'id'),
            Row::string($row, 'email'),
            Row::string($row, 'name'),
            Background::from(Row::string($row, 'background')),
            Row::int($row, 'birth_month'),
            Row::int($row, 'birth_year'),
            ($row['email_verified_at'] ?? null) !== null,
            Row::int($row, 'is_admin') === 1,
            Row::int($row, 'session_epoch'),
            Row::string($row, 'password_hash'),
        );
    }

    /**
     * Keep the password hash out of var_dump() and debug output.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'passwordHash' => '(hidden)'];
    }
}
