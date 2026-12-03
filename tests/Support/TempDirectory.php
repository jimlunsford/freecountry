<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Support;

use PHPUnit\Framework\Attributes\After;

/**
 * Temporary folders for a test, removed after it runs.
 */
trait TempDirectory
{
    /** @var list<string> */
    private array $tempDirectories = [];

    protected function makeTempDirectory(): string
    {
        $path = sys_get_temp_dir() . '/freecountry-test-' . bin2hex(random_bytes(6));
        if (!mkdir($path, 0700, true)) {
            self::fail('Could not create a temporary folder.');
        }

        $this->tempDirectories[] = $path;

        return $path;
    }

    /**
     * Write a file, creating its folder first.
     */
    protected static function writeFile(string $path, string $contents): void
    {
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0700, true)) {
            self::fail(sprintf('Could not create %s.', $directory));
        }

        if (file_put_contents($path, $contents) === false) {
            self::fail(sprintf('Could not write %s.', $path));
        }
    }

    #[After]
    protected function removeTempDirectories(): void
    {
        foreach ($this->tempDirectories as $path) {
            self::removeTree($path);
        }

        $this->tempDirectories = [];
    }

    private static function removeTree(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);

            return;
        }

        if (!is_dir($path)) {
            return;
        }

        $entries = scandir($path);
        foreach ($entries === false ? [] : $entries as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                self::removeTree($path . '/' . $entry);
            }
        }

        rmdir($path);
    }
}
