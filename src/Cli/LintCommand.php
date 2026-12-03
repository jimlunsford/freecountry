<?php

declare(strict_types=1);

namespace FreeCountry\Cli;

/**
 * bin/lint: check every PHP file in the project for syntax errors with "php -l".
 *
 * Covers .php files and the extensionless PHP scripts in bin/.
 */
final class LintCommand
{
    private const FOLDERS = ['bin', 'config', 'migrations', 'public', 'src', 'templates', 'tests'];

    /**
     * @param resource $out
     * @param resource $err
     */
    public function __construct(
        private readonly string $projectRoot,
        private readonly mixed $out,
        private readonly mixed $err,
    ) {
    }

    public function run(): int
    {
        $files = $this->files();
        $failed = 0;

        foreach ($files as $file) {
            $output = [];
            $code = 0;
            exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $output, $code);
            if ($code !== 0) {
                $failed++;
                $this->write($this->err, implode("\n", $output) . "\n");
            }
        }

        if ($failed > 0) {
            $this->write($this->err, sprintf("%d of %d files have syntax errors.\n", $failed, count($files)));

            return 1;
        }

        $this->write($this->out, sprintf("No syntax errors in %d files.\n", count($files)));

        return 0;
    }

    /**
     * @return list<string>
     */
    public function files(): array
    {
        $files = [];

        foreach (self::FOLDERS as $folder) {
            $path = $this->projectRoot . '/' . $folder;
            if (!is_dir($path)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            );
            foreach ($iterator as $file) {
                if (!$file instanceof \SplFileInfo || !$file->isFile()) {
                    continue;
                }
                $name = $file->getPathname();
                if (str_ends_with($name, '.php') || ($folder === 'bin' && self::isPhpScript($name))) {
                    $files[] = $name;
                }
            }
        }

        sort($files);

        return $files;
    }

    private static function isPhpScript(string $file): bool
    {
        $handle = fopen($file, 'r');
        if ($handle === false) {
            return false;
        }
        $firstLine = (string) fgets($handle);
        fclose($handle);

        return str_starts_with($firstLine, '#!') && str_contains($firstLine, 'php');
    }

    private function write(mixed $stream, string $text): void
    {
        if (is_resource($stream)) {
            fwrite($stream, $text);
        }
    }
}
