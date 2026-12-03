<?php

declare(strict_types=1);

namespace FreeCountry\Config;

use FreeCountry\Support\Paths;
use FreeCountry\Support\Settings;

/**
 * Finds, loads and validates the real config file.
 *
 * The file lives outside the project folder. Its path comes from the FREECOUNTRY_CONFIG
 * environment variable. config/config.example.php documents every key.
 *
 * Validation is strict on purpose: a missing key or a wrong type stops the app with a clear
 * message instead of failing later. Every key is required, so a misspelled key stops it too, as
 * a missing key.
 *
 * Keys the code doesn't know are allowed. Then a new key can go into the config before the
 * release that reads it, and a rollback to an older release still starts.
 */
final class ConfigLoader
{
    public const ENV_VAR = 'FREECOUNTRY_CONFIG';

    /**
     * Every config key and its type. All keys are required.
     */
    public const KEYS = [
        'app.env' => 'string',
        'app.url' => 'string',
        'app.test_error_button' => 'bool',
        'db.host' => 'string',
        'db.port' => 'int',
        'db.name' => 'string',
        'db.user' => 'string',
        'db.password' => 'string',
        'session.secure' => 'bool',
        'log.path' => 'string',
        'mail.transport' => 'string',
        'mail.smtp.host' => 'string',
        'mail.smtp.port' => 'int',
        'mail.smtp.user' => 'string',
        'mail.smtp.password' => 'string',
        'content.path' => 'string',
    ];

    private const TYPE_NAMES = [
        'string' => 'text in quotes',
        'int' => 'a whole number',
        'bool' => 'true or false',
    ];

    public function __construct(private readonly string $projectRoot)
    {
    }

    /**
     * Load the config file named by the FREECOUNTRY_CONFIG environment variable.
     */
    public function fromEnvironment(): Config
    {
        $path = $_SERVER[self::ENV_VAR] ?? getenv(self::ENV_VAR);
        if (!is_string($path) || trim($path) === '') {
            throw new ConfigException(sprintf(
                'Set the %s environment variable to the full path of your config file. '
                . 'Copy config/config.example.php to a folder outside the project to start one.',
                self::ENV_VAR,
            ));
        }

        return $this->load($path);
    }

    public function load(string $path): Config
    {
        $real = realpath($path);
        if ($real === false || !is_file($real)) {
            throw new ConfigException(sprintf('Config file not found: %s', $path));
        }

        if (Paths::isInside($real, $this->projectRoot)) {
            throw new ConfigException(
                'The config file must live outside the project folder, so secrets never end up in git.',
            );
        }

        $data = (static fn (string $file): mixed => require $file)($real);
        if (!is_array($data)) {
            throw new ConfigException('The config file must return an array. See config/config.example.php.');
        }

        return $this->fromArray($data);
    }

    /**
     * Validate a config array and wrap it. Tests use this directly.
     *
     * @param array<array-key, mixed> $data
     */
    public function fromArray(array $data): Config
    {
        $problems = $this->checkKeys(Settings::flattenArray($data));
        $config = new Config($data);

        if ($problems === []) {
            $problems = $this->checkValues($config);
        }

        if ($problems !== []) {
            throw new ConfigException("The config file has problems:\n- " . implode("\n- ", $problems));
        }

        return $config;
    }

    /**
     * @param array<string, mixed> $flat
     * @return list<string>
     */
    private function checkKeys(array $flat): array
    {
        $problems = [];

        foreach (self::KEYS as $key => $type) {
            if (!array_key_exists($key, $flat)) {
                $problems[] = sprintf('Missing key "%s".', $key);
                continue;
            }

            $value = $flat[$key];
            $valid = match ($type) {
                'string' => is_string($value),
                'int' => is_int($value),
                'bool' => is_bool($value),
            };
            if (!$valid) {
                $problems[] = sprintf(
                    'Key "%s" must be %s, got %s.',
                    $key,
                    self::TYPE_NAMES[$type],
                    get_debug_type($value),
                );
            }
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function checkValues(Config $config): array
    {
        $problems = [];

        $environments = [Config::PRODUCTION, Config::DEVELOPMENT];
        if (!in_array($config->environment(), $environments, true)) {
            $problems[] = sprintf('Key "app.env" must be one of: %s.', implode(', ', $environments));
        }

        if ($config->isProduction() && !$config->bool('session.secure')) {
            $problems[] = 'Key "session.secure" must be true in production, so the session cookie only travels over HTTPS.';
        }

        if ($config->isProduction() && $config->bool('app.test_error_button')) {
            $problems[] = 'Key "app.test_error_button" must be false in production. The button is a development tool.';
        }

        $url = $config->string('app.url');
        if (preg_match(Config::URL, $url) !== 1) {
            $problems[] = 'Key "app.url" must be the site address with no path or trailing slash, like "https://dev.freecountrygame.com".';
        } elseif ($config->isProduction() && !str_starts_with($url, 'https://')) {
            $problems[] = 'Key "app.url" must start with https:// in production.';
        }

        $transports = [Config::MAIL_SMTP, Config::MAIL_LOG];
        $transport = $config->string('mail.transport');
        if (!in_array($transport, $transports, true)) {
            $problems[] = sprintf('Key "mail.transport" must be one of: %s.', implode(', ', $transports));
        } elseif ($config->isProduction() && $transport === Config::MAIL_LOG) {
            $problems[] = 'Key "mail.transport" must be "smtp" in production, so players get their emails.';
        }

        if ($transport === Config::MAIL_SMTP) {
            foreach (['mail.smtp.host', 'mail.smtp.user', 'mail.smtp.password'] as $key) {
                if (trim($config->string($key)) === '') {
                    $problems[] = sprintf('Key "%s" must not be empty when mail.transport is "smtp".', $key);
                }
            }
        }

        $smtpPort = $config->int('mail.smtp.port');
        if ($smtpPort < 1 || $smtpPort > 65535) {
            $problems[] = 'Key "mail.smtp.port" must be between 1 and 65535.';
        }

        foreach (['db.host', 'db.name', 'db.user'] as $key) {
            if (trim($config->string($key)) === '') {
                $problems[] = sprintf('Key "%s" must not be empty.', $key);
            }
        }

        $port = $config->int('db.port');
        if ($port < 1 || $port > 65535) {
            $problems[] = 'Key "db.port" must be between 1 and 65535.';
        }

        $logPath = $config->string('log.path');
        if (!Paths::isAbsolute($logPath)) {
            $problems[] = 'Key "log.path" must be a full (absolute) path.';
        } elseif (Paths::isInside($logPath, $this->projectRoot . '/public')) {
            $problems[] = 'Key "log.path" must point outside public/, so logs are never served on the web.';
        }

        $contentPath = $config->string('content.path');
        if ($contentPath !== '') {
            $segments = explode('/', str_replace('\\', '/', $contentPath));
            if (!Paths::isAbsolute($contentPath) && in_array('..', $segments, true)) {
                $problems[] = 'Key "content.path" must be a full path, or a path inside the project folder without "..".';
            } elseif (!is_dir($config->contentPath($this->projectRoot))) {
                $problems[] = sprintf('Key "content.path" points to a folder that does not exist: %s', $contentPath);
            } elseif (Paths::isInside($config->contentPath($this->projectRoot), $this->projectRoot . '/public')) {
                $problems[] = 'Key "content.path" must point outside public/, so the private writing is never served on the web.';
            }
        }

        return $problems;
    }
}
