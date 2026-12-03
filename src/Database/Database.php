<?php

declare(strict_types=1);

namespace FreeCountry\Database;

use FreeCountry\Config\Config;
use PDO;
use PDOStatement;

/**
 * A thin wrapper around PDO for MariaDB that only speaks in prepared statements.
 *
 * Every query goes through prepare() and execute(), with values passed separately
 * from the SQL. There is deliberately no method that runs a raw SQL string with
 * values pasted into it.
 *
 * The connection opens on first use, so pages that never touch the database never connect.
 * The session time zone is UTC, so every stored time is UTC.
 */
final class Database
{
    private ?PDO $pdo = null;

    public function __construct(
        private readonly string $dsn,
        private readonly string $user,
        #[\SensitiveParameter]
        private readonly string $password,
    ) {
    }

    public static function fromConfig(Config $config): self
    {
        return self::fromSettings(
            $config->string('db.host'),
            $config->int('db.port'),
            $config->string('db.name'),
            $config->string('db.user'),
            $config->string('db.password'),
        );
    }

    /**
     * Use host "localhost" to connect through MariaDB's local socket.
     */
    public static function fromSettings(
        string $host,
        int $port,
        string $name,
        string $user,
        #[\SensitiveParameter]
        string $password,
    ): self {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $name);

        return new self($dsn, $user, $password);
    }

    public function pdo(): PDO
    {
        if ($this->pdo === null) {
            $this->pdo = new PDO($this->dsn, $this->user, $this->password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                // Real server-side prepared statements, never emulated ones.
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
            $this->run("SET time_zone = '+00:00'");
            $this->run(
                "SET SESSION sql_mode = 'STRICT_ALL_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'",
            );
        }

        return $this->pdo;
    }

    /**
     * Prepare and run one statement. Pass values in $params, never in the SQL string.
     *
     * @param array<int|string, scalar|null> $params Positional (?) or named (:name) values.
     */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->pdo()->prepare($sql);

        foreach ($params as $key => $value) {
            $statement->bindValue(
                is_int($key) ? $key + 1 : ':' . ltrim($key, ':'),
                is_bool($value) ? (int) $value : $value,
                match (true) {
                    $value === null => PDO::PARAM_NULL,
                    is_int($value), is_bool($value) => PDO::PARAM_INT,
                    default => PDO::PARAM_STR,
                },
            );
        }

        $statement->execute();

        return $statement;
    }

    /**
     * @param array<int|string, scalar|null> $params
     * @return array<string, mixed>|null The first row, or null if there is none.
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();

        return is_array($row) ? self::row($row) : null;
    }

    /**
     * @param array<int|string, scalar|null> $params
     * @return list<array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        $rows = [];
        foreach ($this->run($sql, $params)->fetchAll() as $row) {
            if (is_array($row)) {
                $rows[] = self::row($row);
            }
        }

        return $rows;
    }

    /**
     * The first column of the first row, or null if there is no row.
     *
     * @param array<int|string, scalar|null> $params
     */
    public function fetchValue(string $sql, array $params = []): mixed
    {
        $value = $this->run($sql, $params)->fetchColumn();

        return $value === false ? null : $value;
    }

    /**
     * Run a statement that changes data and return how many rows it touched.
     *
     * @param array<int|string, scalar|null> $params
     */
    public function execute(string $sql, array $params = []): int
    {
        return $this->run($sql, $params)->rowCount();
    }

    public function lastInsertId(): int
    {
        return (int) $this->pdo()->lastInsertId();
    }

    /**
     * Run $work inside a transaction. Commits if it returns, rolls back if it throws.
     *
     * @template T
     * @param callable(self): T $work
     * @return T
     */
    public function transaction(callable $work): mixed
    {
        $pdo = $this->pdo();
        $pdo->beginTransaction();

        try {
            $result = $work($this);
            $pdo->commit();

            return $result;
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * A fetched row keyed by column name.
     *
     * @param array<array-key, mixed> $row
     * @return array<string, mixed>
     */
    private static function row(array $row): array
    {
        $named = [];
        foreach ($row as $column => $value) {
            $named[(string) $column] = $value;
        }

        return $named;
    }

    /**
     * Keep the password out of var_dump() and debug output.
     *
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['dsn' => $this->dsn, 'user' => $this->user, 'password' => '(hidden)'];
    }
}
