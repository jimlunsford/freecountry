<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Config;

use FreeCountry\Config\Config;
use FreeCountry\Config\ConfigException;
use FreeCountry\Config\ConfigLoader;
use FreeCountry\Support\Settings;
use FreeCountry\Tests\Support\TempDirectory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigLoaderTest extends TestCase
{
    use TempDirectory;

    private const ROOT = __DIR__ . '/../../..';

    public function testLoadsAValidConfigFile(): void
    {
        $dir = $this->makeTempDirectory();
        $file = $dir . '/config.php';
        self::writeFile($file, '<?php return ' . var_export($this->validData($dir), true) . ';');

        $config = $this->loader()->load($file);

        self::assertTrue($config->isProduction());
        self::assertFalse($config->isDevelopment());
        self::assertSame('freecountry', $config->string('db.name'));
        self::assertSame(3306, $config->int('db.port'));
        self::assertTrue($config->bool('session.secure'));
    }

    public function testTheExampleDocumentsEveryKeyAndNothingElse(): void
    {
        $example = require self::ROOT . '/config/config.example.php';
        self::assertIsArray($example);

        self::assertSame(
            array_keys(ConfigLoader::KEYS),
            array_keys(Settings::flattenArray($example)),
        );
    }

    public function testTheExampleWorksOnceCopiedOutsideTheProject(): void
    {
        $dir = $this->makeTempDirectory();
        copy(self::ROOT . '/config/config.example.php', $dir . '/config.php');

        $config = $this->loader()->load($dir . '/config.php');

        self::assertTrue($config->isDevelopment());
        self::assertSame('', $config->string('db.password'), 'The example must not hold a password.');
        self::assertSame($dir . '/logs/freecountry.log', $config->string('log.path'));
    }

    public function testRefusesAConfigFileInsideTheProject(): void
    {
        $project = $this->makeTempDirectory();
        $file = $project . '/config/config.php';
        self::writeFile($file, '<?php return [];');

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('must live outside the project folder');

        (new ConfigLoader($project))->load($file);
    }

    public function testReportsAMissingFile(): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('Config file not found');

        $this->loader()->load($this->makeTempDirectory() . '/nope.php');
    }

    public function testTheFileMustReturnAnArray(): void
    {
        $file = $this->makeTempDirectory() . '/config.php';
        self::writeFile($file, '<?php return "not an array";');

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('must return an array');

        $this->loader()->load($file);
    }

    public function testReportsEveryMissingKey(): void
    {
        $data = $this->validData($this->makeTempDirectory());
        unset($data['db']['password'], $data['session']);

        $message = $this->problemsFor($data);

        self::assertStringContainsString('Missing key "db.password"', $message);
        self::assertStringContainsString('Missing key "session.secure"', $message);
    }

    public function testAMisspelledKeyIsReportedAsMissing(): void
    {
        $data = $this->validData($this->makeTempDirectory());
        $data['db']['pasword'] = $data['db']['password'];
        unset($data['db']['password']);

        self::assertStringContainsString('Missing key "db.password"', $this->problemsFor($data));
    }

    public function testKeysFromANewerReleaseAreAllowed(): void
    {
        // A key added to the config before the release that reads it, or kept after a rollback.
        $data = $this->validData($this->makeTempDirectory());
        $data['mail']['from_later_release'] = true;
        $data['later'] = ['setting' => 'value'];

        self::assertSame('production', $this->loader()->fromArray($data)->environment());
    }

    public function testReportsWrongTypes(): void
    {
        $data = $this->validData($this->makeTempDirectory());
        $data['db']['port'] = '3306';
        $data['session']['secure'] = 'true';

        $message = $this->problemsFor($data);

        self::assertStringContainsString('Key "db.port" must be a whole number, got string', $message);
        self::assertStringContainsString('Key "session.secure" must be true or false, got string', $message);
    }

    /**
     * @return iterable<string, array{string, mixed, string}>
     */
    public static function badValues(): iterable
    {
        yield 'unknown environment' => ['app.env', 'staging', 'must be one of: production, development'];
        yield 'insecure cookie in production' => ['session.secure', false, 'must be true in production'];
        yield 'empty host' => ['db.host', ' ', 'Key "db.host" must not be empty'];
        yield 'empty database name' => ['db.name', '', 'Key "db.name" must not be empty'];
        yield 'empty user' => ['db.user', '', 'Key "db.user" must not be empty'];
        yield 'port zero' => ['db.port', 0, 'between 1 and 65535'];
        yield 'port too high' => ['db.port', 70000, 'between 1 and 65535'];
        yield 'relative log path' => ['log.path', 'logs/app.log', 'Key "log.path" must be a full (absolute) path'];
        yield 'content path that climbs out' => ['content.path', '../content', 'without ".."'];
        yield 'missing content folder' => ['content.path', '/no/such/folder', 'points to a folder that does not exist'];
        yield 'missing relative content folder' => ['content.path', 'no-such-folder', 'points to a folder that does not exist'];
        yield 'content inside the web root' => ['content.path', 'public/assets', 'must point outside public/'];
        yield 'test error button in production' => ['app.test_error_button', true, 'must be false in production'];
        yield 'site address with a path' => ['app.url', 'https://dev.freecountrygame.com/', 'no path or trailing slash'];
        yield 'site address without a scheme' => ['app.url', 'dev.freecountrygame.com', 'no path or trailing slash'];
        yield 'plain http in production' => ['app.url', 'http://freecountrygame.com', 'must start with https:// in production'];
        yield 'unknown mail transport' => ['mail.transport', 'sendmail', 'must be one of: smtp, log'];
        yield 'emails to the log in production' => ['mail.transport', 'log', 'must be "smtp" in production'];
        yield 'smtp without a key' => ['mail.smtp.password', '', 'Key "mail.smtp.password" must not be empty when mail.transport is "smtp"'];
        yield 'smtp without a login' => ['mail.smtp.user', '', 'Key "mail.smtp.user" must not be empty'];
        yield 'smtp without a host' => ['mail.smtp.host', '', 'Key "mail.smtp.host" must not be empty'];
        yield 'smtp port zero' => ['mail.smtp.port', 0, 'Key "mail.smtp.port" must be between 1 and 65535'];
    }

    #[DataProvider('badValues')]
    public function testRejectsBadValues(string $key, mixed $value, string $expected): void
    {
        $data = self::withValue($this->validData($this->makeTempDirectory()), explode('.', $key), $value);

        self::assertStringContainsString($expected, $this->problemsFor($data));
    }

    public function testLogsMustStayOutOfTheWebRoot(): void
    {
        $data = $this->validData($this->makeTempDirectory());
        $data['log']['path'] = realpath(self::ROOT) . '/public/app.log';

        self::assertStringContainsString('must point outside public/', $this->problemsFor($data));
    }

    public function testAcceptsAnExistingContentFolder(): void
    {
        $dir = $this->makeTempDirectory();
        $data = $this->validData($dir);
        $data['content']['path'] = $dir;

        $config = $this->loader()->fromArray($data);

        self::assertSame($dir, $config->string('content.path'));
        self::assertSame($dir, $config->contentPath('/anywhere'));
    }

    public function testAContentPathCanBeRelativeToTheProjectFolder(): void
    {
        // On the server each release carries its own content/ folder. Here content-sample/ stands in.
        $root = (string) realpath(self::ROOT);
        $data = $this->validData($this->makeTempDirectory());
        $data['content']['path'] = 'content-sample';

        $config = $this->loader()->fromArray($data);

        self::assertSame($root . '/content-sample', $config->contentPath($root));
    }

    public function testAnEmptyContentPathMeansTheSampleContent(): void
    {
        $config = $this->loader()->fromArray($this->validData($this->makeTempDirectory()));

        self::assertSame('/project/content-sample', $config->contentPath('/project'));
    }

    public function testTheTestErrorButtonIsOffUnlessTurnedOnInDevelopment(): void
    {
        $data = $this->validData($this->makeTempDirectory());
        self::assertFalse($this->loader()->fromArray($data)->testErrorButton());

        $data['app']['env'] = 'development';
        self::assertFalse($this->loader()->fromArray($data)->testErrorButton());

        $data['app']['test_error_button'] = true;
        self::assertTrue($this->loader()->fromArray($data)->testErrorButton());
    }

    public function testFromEnvironmentNeedsTheVariable(): void
    {
        self::assertArrayNotHasKey(ConfigLoader::ENV_VAR, $_SERVER);
        self::assertFalse(getenv(ConfigLoader::ENV_VAR));

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('Set the FREECOUNTRY_CONFIG environment variable');

        $this->loader()->fromEnvironment();
    }

    public function testFromEnvironmentLoadsTheNamedFile(): void
    {
        $dir = $this->makeTempDirectory();
        $file = $dir . '/config.php';
        self::writeFile($file, '<?php return ' . var_export($this->validData($dir), true) . ';');
        $_SERVER[ConfigLoader::ENV_VAR] = $file;

        try {
            self::assertSame(Config::PRODUCTION, $this->loader()->fromEnvironment()->environment());
        } finally {
            unset($_SERVER[ConfigLoader::ENV_VAR]);
        }
    }

    public function testDebugOutputHidesThePassword(): void
    {
        $config = $this->loader()->fromArray($this->validData($this->makeTempDirectory()));

        ob_start();
        var_dump($config);
        $dump = (string) ob_get_clean();

        self::assertStringNotContainsString('hunter2-secret', $dump);
        self::assertStringNotContainsString('relay-key-secret', $dump, 'The SMTP key stays hidden too.');
    }

    /**
     * The config data with one nested key, like mail.smtp.port, set to a new value.
     *
     * @param array<array-key, mixed> $data
     * @param list<string> $path
     * @return array<array-key, mixed>
     */
    private static function withValue(array $data, array $path, mixed $value): array
    {
        $key = array_shift($path);
        if ($key === null) {
            return $data;
        }

        if ($path === []) {
            $data[$key] = $value;
        } else {
            $child = $data[$key] ?? [];
            $data[$key] = self::withValue(is_array($child) ? $child : [], $path, $value);
        }

        return $data;
    }

    private function loader(): ConfigLoader
    {
        return new ConfigLoader((string) realpath(self::ROOT));
    }

    /**
     * @return array{app: array<string, mixed>, db: array<string, mixed>, session: array<string, mixed>, log: array<string, mixed>, mail: array{transport: string, smtp: array<string, mixed>}, content: array<string, mixed>}
     */
    private function validData(string $dir): array
    {
        return [
            'app' => ['env' => 'production', 'url' => 'https://freecountrygame.com', 'test_error_button' => false],
            'db' => [
                'host' => '127.0.0.1',
                'port' => 3306,
                'name' => 'freecountry',
                'user' => 'freecountry',
                'password' => 'hunter2-secret',
            ],
            'session' => ['secure' => true],
            'log' => ['path' => $dir . '/logs/freecountry.log'],
            'mail' => [
                'transport' => 'smtp',
                'smtp' => ['host' => 'smtp-relay.example.com', 'port' => 465, 'user' => 'relay-user', 'password' => 'relay-key-secret'],
            ],
            'content' => ['path' => ''],
        ];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function problemsFor(array $data): string
    {
        try {
            $this->loader()->fromArray($data);
        } catch (ConfigException $exception) {
            return $exception->getMessage();
        }

        self::fail('Expected the config to be rejected.');
    }
}
