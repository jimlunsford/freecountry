<?php

declare(strict_types=1);

namespace FreeCountry\Database;

use FreeCountry\Support\Files;

/**
 * Applies numbered SQL migrations in order and records each one.
 *
 * Applied migrations are tracked in the schema_migrations table, which the first
 * migration creates. Each row stores the file's checksum, so an edited migration
 * shows up in the status report.
 *
 * Migrations are forward-only. MariaDB commits table changes right away, so a failed
 * migration can be half applied. Keep each one small. To undo a release, restore the
 * database backup taken before migrating.
 */
final class Migrator
{
    public const TABLE = 'schema_migrations';

    /** Seconds to wait for another migration run to finish. */
    private const LOCK_TIMEOUT = 10;

    public function __construct(
        private readonly Database $db,
        private readonly string $directory,
        private readonly int $lockWaitSeconds = self::LOCK_TIMEOUT,
    ) {
    }

    /**
     * Every migration file, sorted by number.
     *
     * @return list<Migration>
     */
    public function available(): array
    {
        if (!is_dir($this->directory)) {
            throw new MigrationException(sprintf('The migrations folder %s does not exist.', $this->directory));
        }
        $paths = Files::glob(rtrim($this->directory, '/') . '/*.sql');

        $migrations = [];
        $byNumber = [];
        foreach ($paths as $path) {
            $migration = Migration::fromPath($path);
            if (isset($byNumber[$migration->number])) {
                throw new MigrationException(sprintf(
                    'Two migrations share number %04d: %s and %s.',
                    $migration->number,
                    $byNumber[$migration->number],
                    $migration->name,
                ));
            }
            $byNumber[$migration->number] = $migration->name;
            $migrations[] = $migration;
        }

        usort($migrations, static fn (Migration $a, Migration $b): int => $a->number <=> $b->number);

        return $migrations;
    }

    /**
     * Names of applied migrations, mapped to the checksum recorded when they ran.
     *
     * @return array<string, string>
     */
    public function applied(): array
    {
        if (!$this->trackingTableExists()) {
            return [];
        }

        $applied = [];
        $rows = $this->db->fetchAll(
            'SELECT migration, checksum FROM ' . self::TABLE . ' ORDER BY migration',
        );
        foreach ($rows as $row) {
            $name = $row['migration'] ?? null;
            $checksum = $row['checksum'] ?? null;
            if (is_string($name) && is_string($checksum)) {
                $applied[$name] = $checksum;
            }
        }

        return $applied;
    }

    /**
     * @return list<Migration>
     */
    public function pending(): array
    {
        $applied = $this->applied();

        return array_values(array_filter(
            $this->available(),
            static fn (Migration $migration): bool => !isset($applied[$migration->name]),
        ));
    }

    /**
     * Applied migrations whose file no longer matches the recorded checksum.
     *
     * @return list<string>
     */
    public function changed(): array
    {
        $applied = $this->applied();
        $changed = [];

        foreach ($this->available() as $migration) {
            if (isset($applied[$migration->name]) && $applied[$migration->name] !== $migration->checksum()) {
                $changed[] = $migration->name;
            }
        }

        return $changed;
    }

    /**
     * Apply every pending migration in order. Stops at the first failure.
     *
     * @param (callable(Migration): void)|null $beforeEach Called before each migration runs, for progress output.
     * @return list<string> Names of the migrations applied.
     */
    public function migrate(?callable $beforeEach = null): array
    {
        // Lock names are server-wide, so include the database name: the live and dev
        // databases can share one MariaDB server.
        $database = $this->db->fetchValue('SELECT DATABASE()');
        if (!is_string($database)) {
            throw new MigrationException('No database selected. Check db.name in the config file.');
        }

        $lock = 'freecountry_migrate:' . $database;
        if ($this->db->fetchValue('SELECT GET_LOCK(?, ?)', [$lock, $this->lockWaitSeconds]) !== 1) {
            throw new MigrationException('Another migration run is in progress. Try again in a moment.');
        }

        try {
            $done = [];
            foreach ($this->pending() as $migration) {
                if ($beforeEach !== null) {
                    $beforeEach($migration);
                }
                $this->apply($migration);
                $done[] = $migration->name;
            }

            return $done;
        } finally {
            $this->db->fetchValue('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    private function apply(Migration $migration): void
    {
        $statements = $migration->statements();
        if ($statements === []) {
            throw new MigrationException(sprintf('Migration %s has no SQL statements.', $migration->name));
        }

        foreach ($statements as $index => $sql) {
            try {
                $this->db->run($sql);
            } catch (\PDOException $exception) {
                throw new MigrationException(sprintf(
                    'Migration %s failed at statement %d: %s',
                    $migration->name,
                    $index + 1,
                    $exception->getMessage(),
                ), 0, $exception);
            }
        }

        if (!$this->trackingTableExists()) {
            throw new MigrationException(sprintf(
                'The %s table does not exist after running %s. The first migration must create it.',
                self::TABLE,
                $migration->name,
            ));
        }

        $this->db->execute(
            'INSERT INTO ' . self::TABLE . ' (migration, checksum, applied_at) VALUES (?, ?, UTC_TIMESTAMP())',
            [$migration->name, $migration->checksum()],
        );
    }

    private function trackingTableExists(): bool
    {
        $count = $this->db->fetchValue(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [self::TABLE],
        );

        return is_int($count) && $count > 0;
    }
}
