<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Database;

use FreeCountry\Database\Migration;
use FreeCountry\Database\MigrationException;
use FreeCountry\Support\Files;
use FreeCountry\Tests\Support\TempDirectory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Migration files: names, statements and checksums. No database needed.
 */
final class MigrationTest extends TestCase
{
    use TempDirectory;

    public function testReadsTheNumberAndNameFromTheFileName(): void
    {
        $path = $this->makeTempDirectory() . '/0042_add_gear_slots.sql';
        self::writeFile($path, 'SELECT 1;');

        $migration = Migration::fromPath($path);

        self::assertSame(42, $migration->number);
        self::assertSame('0042_add_gear_slots', $migration->name);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badNames(): iterable
    {
        yield 'too few digits' => ['42_add_gear.sql'];
        yield 'hyphen' => ['0042-add-gear.sql'];
        yield 'capitals' => ['0042_Add_Gear.sql'];
        yield 'no words' => ['0042.sql'];
        yield 'wrong extension' => ['0042_add_gear.txt'];
    }

    #[DataProvider('badNames')]
    public function testRejectsBadFileNames(string $file): void
    {
        $this->expectException(MigrationException::class);

        Migration::fromPath('/migrations/' . $file);
    }

    public function testSplitsOnSemicolonsAtTheEndOfALine(): void
    {
        $sql = "CREATE TABLE a (x INT);\nINSERT INTO a VALUES (1);  \nINSERT INTO a VALUES (2);";

        self::assertSame(
            ['CREATE TABLE a (x INT)', 'INSERT INTO a VALUES (1)', 'INSERT INTO a VALUES (2)'],
            Migration::split($sql),
        );
    }

    public function testKeepsSemicolonsInsideALine(): void
    {
        self::assertSame(["INSERT INTO a VALUES ('one; two')"], Migration::split("INSERT INTO a VALUES ('one; two');\n"));
    }

    public function testDropsChunksThatAreOnlyComments(): void
    {
        $sql = "-- Adds a table.\n/* A longer\n   note. */\nCREATE TABLE a (x INT);\n-- Trailing note;\n";

        $statements = Migration::split($sql);

        self::assertCount(1, $statements);
        self::assertStringContainsString('CREATE TABLE a (x INT)', $statements[0]);
    }

    public function testWindowsLineEndingsWork(): void
    {
        self::assertCount(2, Migration::split("SELECT 1;\r\nSELECT 2;\r\n"));
    }

    public function testTheChecksumFollowsTheContent(): void
    {
        $path = $this->makeTempDirectory() . '/0001_test.sql';
        self::writeFile($path, 'SELECT 1;');
        $before = Migration::fromPath($path)->checksum();

        self::writeFile($path, 'SELECT 2;');

        self::assertNotSame($before, Migration::fromPath($path)->checksum());
        self::assertSame(hash('sha256', 'SELECT 2;'), Migration::fromPath($path)->checksum());
    }

    public function testEveryFileInMigrationsIsNamedCorrectly(): void
    {
        $files = Files::glob(__DIR__ . '/../../../migrations/*');

        self::assertNotSame([], $files);
        foreach ($files as $file) {
            self::assertMatchesRegularExpression(Migration::FILENAME, basename($file));
        }
    }

    public function testTheFirstMigrationOnlyCreatesTheTrackingTable(): void
    {
        $statements = Migration::fromPath(__DIR__ . '/../../../migrations/0001_create_schema_migrations.sql')->statements();

        self::assertCount(1, $statements);
        self::assertStringContainsString('CREATE TABLE schema_migrations', $statements[0]);
    }
}
