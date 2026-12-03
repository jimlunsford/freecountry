<?php

declare(strict_types=1);

namespace FreeCountry\Config;

use FreeCountry\Support\Paths;
use FreeCountry\Support\Settings;

/**
 * The site's runtime settings: environment, database, session, log and content paths.
 *
 * Build it with ConfigLoader, which validates every key first.
 * Game numbers never live here. They live in the balance file.
 */
final class Config extends Settings
{
    public const PRODUCTION = 'production';
    public const DEVELOPMENT = 'development';

    /**
     * @param array<array-key, mixed> $data
     */
    public function __construct(array $data)
    {
        parent::__construct($data, 'config');
    }

    public function environment(): string
    {
        return $this->string('app.env');
    }

    public function isProduction(): bool
    {
        return $this->environment() === self::PRODUCTION;
    }

    public function isDevelopment(): bool
    {
        return $this->environment() === self::DEVELOPMENT;
    }

    /**
     * The content folder to read. content.path may be a full path, or a path relative to the
     * project folder (on the server, each release carries its own content/ folder). Empty means
     * the placeholder content in content-sample/.
     */
    public function contentPath(string $projectRoot): string
    {
        $path = $this->string('content.path');

        return match (true) {
            $path === '' => $projectRoot . '/content-sample',
            Paths::isAbsolute($path) => $path,
            default => $projectRoot . '/' . $path,
        };
    }

    /**
     * True when the style guide may show the "Force a test error" button. Development only.
     */
    public function testErrorButton(): bool
    {
        return $this->isDevelopment() && $this->bool('app.test_error_button');
    }

    /**
     * Keep secrets out of var_dump() and debug output.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        $flat = $this->flatten();
        foreach (array_keys($flat) as $key) {
            if (str_contains($key, 'password')) {
                $flat[$key] = '(hidden)';
            }
        }

        return $flat;
    }
}
