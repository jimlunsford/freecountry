<?php

declare(strict_types=1);

namespace FreeCountry\Config;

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
