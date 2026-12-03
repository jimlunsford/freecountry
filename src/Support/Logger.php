<?php

declare(strict_types=1);

namespace FreeCountry\Support;

/**
 * Writes plain-text log lines to one file outside the web root.
 *
 * Line format: [2026-12-03T04:00:00Z] ERROR message {"context":"as json"}
 * Times are UTC. Message text is kept to one line so a forged newline cannot fake an entry.
 * If the file cannot be written, the line goes to PHP's own error log instead of vanishing.
 */
final class Logger
{
    public function __construct(private readonly string $path)
    {
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function error(string $message, array $context = [], string $detail = ''): void
    {
        $this->write('ERROR', $message, $context, $detail);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string $message, array $context = []): void
    {
        $this->write('WARNING', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function info(string $message, array $context = []): void
    {
        $this->write('INFO', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     * @param string $detail Extra lines, such as a stack trace. Each is indented under the entry.
     */
    private function write(string $level, string $message, array $context, string $detail = ''): void
    {
        $line = sprintf('[%s] %s %s', gmdate('Y-m-d\TH:i:s\Z'), $level, self::oneLine($message));

        if ($context !== []) {
            $json = json_encode(
                $context,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR,
            );
            $line .= ' ' . ($json === false ? '{}' : $json);
        }

        if ($detail !== '') {
            $line .= "\n    " . str_replace("\n", "\n    ", rtrim(str_replace("\r", '', $detail)));
        }

        $directory = dirname($this->path);
        if (!is_dir($directory)) {
            @mkdir($directory, 0750, true);
        }

        if (@file_put_contents($this->path, $line . "\n", FILE_APPEND | LOCK_EX) === false) {
            error_log('[freecountry] ' . $line);
        }
    }

    private static function oneLine(string $text): string
    {
        return str_replace(["\r\n", "\r", "\n"], ' | ', $text);
    }
}
