<?php

declare(strict_types=1);

namespace FreeCountry\Database;

use FreeCountry\Support\Time;

/**
 * Typed reads from a fetched row. A column that isn't the expected type is a bug, so it throws
 * instead of quietly becoming 0 or "".
 */
final class Row
{
    /**
     * @param array<string, mixed> $row
     */
    public static function int(array $row, string $column): int
    {
        $value = $row[$column] ?? null;
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/\A-?\d+\z/', $value) === 1) {
            return (int) $value;
        }

        throw new \UnexpectedValueException(sprintf('Column %s is not a whole number.', $column));
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function nullableInt(array $row, string $column): ?int
    {
        return ($row[$column] ?? null) === null ? null : self::int($row, $column);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function string(array $row, string $column): string
    {
        $value = $row[$column] ?? null;
        if (!is_string($value)) {
            throw new \UnexpectedValueException(sprintf('Column %s is not text.', $column));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function nullableString(array $row, string $column): ?string
    {
        return ($row[$column] ?? null) === null ? null : self::string($row, $column);
    }

    /**
     * A DATETIME column, read as UTC.
     *
     * @param array<string, mixed> $row
     */
    public static function time(array $row, string $column): \DateTimeImmutable
    {
        return Time::fromDb(self::string($row, $column));
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function nullableTime(array $row, string $column): ?\DateTimeImmutable
    {
        $value = self::nullableString($row, $column);

        return $value === null ? null : Time::fromDb($value);
    }
}
