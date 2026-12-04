<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Support;

use FreeCountry\Database\Database;
use PHPUnit\Framework\TestCase;

/**
 * Base class for tests that need a real MariaDB database.
 *
 * Set these environment variables to run them:
 *   FC_TEST_DB_HOST, FC_TEST_DB_PORT (default 3306), FC_TEST_DB_NAME, FC_TEST_DB_USER, FC_TEST_DB_PASSWORD
 *
 * Every test starts with an empty database: all tables are dropped first. To keep a
 * real database safe, the name must end in "_test".
 *
 * Without the variables these tests are skipped on a laptop, but they fail on CI,
 * so a broken setup can never pass quietly.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected Database $db;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = self::connect();
        $this->dropAllTables();
    }

    protected function tearDown(): void
    {
        // A finished test often sits in a reference cycle (a test clock that reads $this->now
        // points back at the test), so PHP frees it, and closes its database connection, only
        // when it collects cycles. Collect after every test so connections never pile up past
        // the database server's limit.
        gc_collect_cycles();

        parent::tearDown();
    }

    /**
     * The test database settings, or a skip (or failure on CI) when they are missing.
     *
     * @return array{host: string, port: int, name: string, user: string, password: string}
     */
    protected static function settings(): array
    {
        $read = static function (string $name): string {
            $value = getenv($name);

            return is_string($value) ? $value : '';
        };

        $settings = [
            'host' => $read('FC_TEST_DB_HOST'),
            'port' => (int) ($read('FC_TEST_DB_PORT') !== '' ? $read('FC_TEST_DB_PORT') : '3306'),
            'name' => $read('FC_TEST_DB_NAME'),
            'user' => $read('FC_TEST_DB_USER'),
            'password' => $read('FC_TEST_DB_PASSWORD'),
        ];

        if ($settings['host'] === '' || $settings['name'] === '' || $settings['user'] === '') {
            if (getenv('CI') !== false) {
                self::fail('Database tests must run on CI. Set FC_TEST_DB_HOST, FC_TEST_DB_NAME and FC_TEST_DB_USER.');
            }

            self::markTestSkipped('Set FC_TEST_DB_HOST, FC_TEST_DB_NAME, FC_TEST_DB_USER and FC_TEST_DB_PASSWORD to run database tests.');
        }

        if (!str_ends_with($settings['name'], '_test')) {
            self::fail('The test database name must end in "_test". These tests delete everything in it.');
        }

        return $settings;
    }

    private static function connect(): Database
    {
        $settings = self::settings();

        return Database::fromSettings(
            $settings['host'],
            $settings['port'],
            $settings['name'],
            $settings['user'],
            $settings['password'],
        );
    }

    private function dropAllTables(): void
    {
        $tables = $this->db->fetchAll(
            'SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()',
        );

        $this->db->run('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($tables as $table) {
            $name = $table['name'] ?? null;
            if (is_string($name)) {
                // Table names cannot be bound as parameters, so quote the identifier.
                $this->db->run('DROP TABLE IF EXISTS `' . str_replace('`', '``', $name) . '`');
            }
        }
        $this->db->run('SET FOREIGN_KEY_CHECKS = 1');
    }
}
