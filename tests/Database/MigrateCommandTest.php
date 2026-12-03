<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database;

use FreeCountry\Cli\MigrateCommand;
use FreeCountry\Config\ConfigLoader;
use FreeCountry\Tests\Support\DatabaseTestCase;
use FreeCountry\Tests\Support\TempDirectory;

/**
 * bin/migrate, run against the test database with a config file made for the test.
 */
final class MigrateCommandTest extends DatabaseTestCase
{
    use TempDirectory;

    private const ROOT = __DIR__ . '/../..';

    protected function setUp(): void
    {
        parent::setUp();

        $settings = self::settings();
        $dir = $this->makeTempDirectory();
        self::writeFile($dir . '/config.php', '<?php return ' . var_export([
            'app' => ['env' => 'development', 'url' => 'http://127.0.0.1:8000', 'test_error_button' => false],
            'db' => [
                'host' => $settings['host'],
                'port' => $settings['port'],
                'name' => $settings['name'],
                'user' => $settings['user'],
                'password' => $settings['password'],
            ],
            'session' => ['secure' => false],
            'log' => ['path' => $dir . '/logs/freecountry.log'],
            'mail' => ['transport' => 'log', 'smtp' => ['host' => '', 'port' => 465, 'user' => '', 'password' => '']],
            'content' => ['path' => ''],
        ], true) . ';');

        $_SERVER[ConfigLoader::ENV_VAR] = $dir . '/config.php';
    }

    protected function tearDown(): void
    {
        unset($_SERVER[ConfigLoader::ENV_VAR]);

        parent::tearDown();
    }

    public function testAppliesPendingMigrationsAndSaysSo(): void
    {
        [$code, $out, $err] = $this->runCommand([]);

        self::assertSame(0, $code, $err);
        self::assertStringContainsString('Applying 0001_create_schema_migrations', $out);
        self::assertMatchesRegularExpression('/Done\. \d+ migrations? applied\./', $out);
        self::assertSame('', $err);
    }

    public function testASecondRunHasNothingToDo(): void
    {
        $this->runCommand([]);

        [$code, $out] = $this->runCommand([]);

        self::assertSame(0, $code);
        self::assertStringContainsString('Nothing to do. The database is up to date.', $out);
    }

    public function testStatusListsMigrationsAndChangesNothing(): void
    {
        [$code, $out] = $this->runCommand(['--status']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Pending  0001_create_schema_migrations', $out);
        self::assertStringContainsString('0 applied', $out);
        self::assertNull($this->db->fetchValue(
            "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations'",
        ));
    }

    public function testStatusAfterARunShowsApplied(): void
    {
        $this->runCommand([]);

        [, $out] = $this->runCommand(['--status']);

        self::assertStringContainsString('Applied  0001_create_schema_migrations', $out);
        self::assertStringContainsString('0 pending', $out);
    }

    public function testHelpExplainsTheOptions(): void
    {
        [$code, $out] = $this->runCommand(['--help']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Usage: bin/migrate [--status]', $out);
    }

    public function testAnUnknownOptionIsAUsageError(): void
    {
        [$code, , $err] = $this->runCommand(['--force']);

        self::assertSame(2, $code);
        self::assertStringContainsString('Unknown option: --force', $err);
    }

    public function testAMissingConfigIsAPlainError(): void
    {
        $_SERVER[ConfigLoader::ENV_VAR] = '/no/such/config.php';

        [$code, $out, $err] = $this->runCommand([]);

        self::assertSame(1, $code);
        self::assertSame('', $out);
        self::assertStringContainsString('Error: Config file not found', $err);
    }

    /**
     * @param list<string> $args
     * @return array{int, string, string} Exit code, standard output, error output.
     */
    private function runCommand(array $args): array
    {
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        self::assertIsResource($out);
        self::assertIsResource($err);

        $code = (new MigrateCommand((string) realpath(self::ROOT), $out, $err))->run($args);

        rewind($out);
        rewind($err);

        return [$code, (string) stream_get_contents($out), (string) stream_get_contents($err)];
    }
}
