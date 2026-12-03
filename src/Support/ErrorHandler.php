<?php

declare(strict_types=1);

namespace FreeCountry\Support;

/**
 * Turns PHP errors into exceptions, logs every failure, and makes sure players never see details.
 *
 * Each logged failure gets a short reference code. The error page shows only that code,
 * so a player can report it and the log entry can be found with grep.
 */
final class ErrorHandler
{
    private const FATAL_TYPES = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];

    /**
     * @param \Closure(string): void $showErrorPage Sends the generic error page, given the reference code.
     */
    public function __construct(
        private readonly Logger $logger,
        private readonly \Closure $showErrorPage,
    ) {
    }

    /**
     * Install the handlers. Called once, from the front controller or a CLI script.
     */
    public function register(): void
    {
        error_reporting(E_ALL);
        ini_set('display_errors', '0');
        ini_set('display_startup_errors', '0');
        ini_set('log_errors', '1');
        ini_set('error_log', $this->logger->path());
        // Keep function arguments (which can hold passwords) out of stack traces.
        ini_set('zend.exception_ignore_args', '1');

        set_error_handler($this->handleError(...));
        set_exception_handler($this->handleException(...));
        register_shutdown_function($this->handleShutdown(...));
    }

    /**
     * Warnings and notices become exceptions, so bugs surface instead of hiding.
     * Deprecations are only logged, so a PHP upgrade cannot take the site down.
     */
    public function handleError(int $type, string $message, string $file = '', int $line = 0): bool
    {
        if ((error_reporting() & $type) === 0) {
            // Silenced with @ on purpose.
            return false;
        }

        if ($type === E_DEPRECATED || $type === E_USER_DEPRECATED) {
            $this->logger->warning('Deprecated: ' . $message, ['file' => $file, 'line' => $line]);

            return true;
        }

        throw new \ErrorException($message, 0, $type, $file, $line);
    }

    public function handleException(\Throwable $exception): void
    {
        $reference = $this->report($exception);
        ($this->showErrorPage)($reference);
    }

    /**
     * Log an exception and return its reference code.
     */
    public function report(\Throwable $exception): string
    {
        $reference = self::newReference();

        $this->logger->error(
            sprintf('%s: %s', $exception::class, $exception->getMessage()),
            [
                'ref' => $reference,
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ],
            $exception->getTraceAsString(),
        );

        return $reference;
    }

    /**
     * Catch fatal errors that skip the normal handlers, such as running out of memory.
     */
    public function handleShutdown(): void
    {
        $error = error_get_last();
        if ($error === null || !in_array($error['type'], self::FATAL_TYPES, true)) {
            return;
        }

        $reference = self::newReference();
        $this->logger->error('Fatal: ' . $error['message'], [
            'ref' => $reference,
            'file' => $error['file'],
            'line' => $error['line'],
        ]);

        if (!headers_sent()) {
            ($this->showErrorPage)($reference);
        }
    }

    public static function newReference(): string
    {
        return bin2hex(random_bytes(4));
    }
}
