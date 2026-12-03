<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database;

use FreeCountry\Database\Migration;
use FreeCountry\Database\MigrationException;
use FreeCountry\Database\Migrator;
use FreeCountry\Tests\Support\DatabaseTestCase;
use FreeCountry\Tests\Support\TempDirectory;

final class MigratorTest extends DatabaseTestCase
{
    use TempDirectory;

    private const FIRST = __DIR__ . '/../../migrations/0001_create_schema_migrations.sql';

    public function testAFreshDatabaseHasEveryMigrationPending(): void
    {
        $migrator = new Migrator($this->db, $this->migrations([]));

        self::assertSame([], $migrator->applied());
        self::assertSame(['0001_create_schema_migrations'], self::names($migrator->pending()));
    }

    public function testRunsTheRealMigrations(): void
    {
        $migrator = new Migrator($this->db, __DIR__ . '/../../migrations');

        $done = $migrator->migrate();

        self::assertContains('0001_create_schema_migrations', $done);
        self::assertSame([], $migrator->pending());
        self::assertSame([], $migrator->changed());
    }

    public function testAppliesInNumberOrderAndRecordsEachOne(): void
    {
        $dir = $this->migrations([
            '0003_add_level.sql' => "ALTER TABLE players ADD COLUMN level INT NOT NULL DEFAULT 1;\n",
            '0002_create_players.sql' => "CREATE TABLE players (id INT PRIMARY KEY);\nINSERT INTO players (id) VALUES (1);\n",
        ]);
        $migrator = new Migrator($this->db, $dir);
        $seen = [];

        $done = $migrator->migrate(static function (Migration $migration) use (&$seen): void {
            $seen[] = $migration->name;
        });

        $expected = ['0001_create_schema_migrations', '0002_create_players', '0003_add_level'];
        self::assertSame($expected, $done);
        self::assertSame($expected, $seen);
        self::assertSame($expected, array_keys($migrator->applied()));
        self::assertSame(1, $this->db->fetchValue('SELECT level FROM players WHERE id = ?', [1]));

        $row = $this->db->fetchOne('SELECT checksum, applied_at FROM schema_migrations WHERE migration = ?', ['0002_create_players']);
        self::assertNotNull($row);
        self::assertSame(hash_file('sha256', $dir . '/0002_create_players.sql'), $row['checksum']);
        self::assertIsString($row['applied_at']);
    }

    public function testASecondRunDoesNothing(): void
    {
        $migrator = new Migrator($this->db, $this->migrations([]));
        $migrator->migrate();

        self::assertSame([], $migrator->migrate());
        self::assertSame(1, $this->db->fetchValue('SELECT COUNT(*) FROM schema_migrations'));
    }

    public function testRunsOnlyNewMigrationsLater(): void
    {
        $dir = $this->migrations([]);
        $migrator = new Migrator($this->db, $dir);
        $migrator->migrate();

        self::writeFile($dir . '/0002_create_players.sql', "CREATE TABLE players (id INT PRIMARY KEY);\n");

        self::assertSame(['0002_create_players'], $migrator->migrate());
    }

    public function testSpotsAMigrationEditedAfterItRan(): void
    {
        $dir = $this->migrations(['0002_create_players.sql' => "CREATE TABLE players (id INT PRIMARY KEY);\n"]);
        $migrator = new Migrator($this->db, $dir);
        $migrator->migrate();

        self::writeFile($dir . '/0002_create_players.sql', "CREATE TABLE players (id BIGINT PRIMARY KEY);\n");

        self::assertSame(['0002_create_players'], $migrator->changed());
        self::assertSame([], $migrator->pending(), 'An edited migration never runs again.');
    }

    public function testAFailedMigrationNamesTheStatementAndIsNotRecorded(): void
    {
        $dir = $this->migrations([
            '0002_broken.sql' => "CREATE TABLE fine (id INT PRIMARY KEY);\nCREATE TABLE broken (id NOPE);\n",
        ]);
        $migrator = new Migrator($this->db, $dir);

        try {
            $migrator->migrate();
            self::fail('The broken migration should have failed.');
        } catch (MigrationException $exception) {
            self::assertStringContainsString('Migration 0002_broken failed at statement 2', $exception->getMessage());
        }

        self::assertSame(['0001_create_schema_migrations'], array_keys($migrator->applied()));
        self::assertSame(['0002_broken'], self::names($migrator->pending()));
    }

    public function testTheLockIsReleasedAfterARun(): void
    {
        (new Migrator($this->db, $this->migrations([])))->migrate();

        $lock = 'freecountry_migrate:' . self::settings()['name'];
        self::assertSame(1, $this->db->fetchValue('SELECT IS_FREE_LOCK(?)', [$lock]));
    }

    public function testRefusesToRunWhileAnotherRunHoldsTheLock(): void
    {
        $other = \FreeCountry\Database\Database::fromSettings(...array_values(self::settings()));
        $lock = 'freecountry_migrate:' . self::settings()['name'];
        self::assertSame(1, $other->fetchValue('SELECT GET_LOCK(?, 0)', [$lock]));

        try {
            $this->expectException(MigrationException::class);
            $this->expectExceptionMessage('Another migration run is in progress');

            (new Migrator($this->db, $this->migrations([]), 0))->migrate();
        } finally {
            $other->fetchValue('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    public function testTheFirstMigrationMustCreateTheTrackingTable(): void
    {
        $dir = $this->makeTempDirectory();
        self::writeFile($dir . '/0001_create_players.sql', "CREATE TABLE players (id INT PRIMARY KEY);\n");

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('The first migration must create it');

        (new Migrator($this->db, $dir))->migrate();
    }

    public function testTwoFilesCannotShareANumber(): void
    {
        $dir = $this->migrations([
            '0002_create_players.sql' => "SELECT 1;\n",
            '0002_create_items.sql' => "SELECT 1;\n",
        ]);

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('Two migrations share number 0002');

        (new Migrator($this->db, $dir))->available();
    }

    public function testAnEmptyMigrationIsAMistake(): void
    {
        $dir = $this->migrations(['0002_empty.sql' => "-- Nothing here yet.\n"]);

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('has no SQL statements');

        (new Migrator($this->db, $dir))->migrate();
    }

    public function testAMissingFolderIsReported(): void
    {
        $this->expectException(MigrationException::class);

        (new Migrator($this->db, '/no/such/folder'))->available();
    }

    /**
     * A migrations folder with the real first migration plus the given files.
     *
     * @param array<string, string> $files File name => SQL.
     */
    private function migrations(array $files): string
    {
        $dir = $this->makeTempDirectory();
        copy(self::FIRST, $dir . '/' . basename(self::FIRST));
        foreach ($files as $name => $sql) {
            self::writeFile($dir . '/' . $name, $sql);
        }

        return $dir;
    }

    /**
     * @param list<Migration> $migrations
     * @return list<string>
     */
    private static function names(array $migrations): array
    {
        return array_map(static fn (Migration $migration): string => $migration->name, $migrations);
    }
}
