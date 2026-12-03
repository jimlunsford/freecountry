<?php

declare(strict_types=1);

namespace FreeCountry\Http;

/**
 * One incoming HTTP request. Immutable.
 *
 * Built from PHP's globals in production and by hand in tests.
 */
final class Request
{
    /** @var array<string, string> Header names are lowercase. */
    private readonly array $headers;

    /**
     * @param array<array-key, mixed> $query The query string values ($_GET).
     * @param array<array-key, mixed> $post The form body values ($_POST).
     * @param array<string, string> $headers
     * @param array<array-key, mixed> $cookies The cookies the browser sent ($_COOKIE).
     * @param string $ip The address that connected to the web server. Empty when unknown.
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $post = [],
        array $headers = [],
        public readonly array $cookies = [],
        public readonly string $ip = '',
    ) {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $normalized[strtolower($name)] = $value;
        }
        $this->headers = $normalized;
    }

    public static function fromGlobals(): self
    {
        $method = is_string($_SERVER['REQUEST_METHOD'] ?? null) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
        $uri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (is_string($key) && is_string($value) && str_starts_with($key, 'HTTP_')) {
                $headers[str_replace('_', '-', substr($key, 5))] = $value;
            }
        }

        // nginx talks to PHP directly, so REMOTE_ADDR is the visitor. No proxy header is trusted.
        $ip = is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : '';

        return new self($method, self::pathFromUri($uri), $_GET, $_POST, $headers, $_COOKIE, $ip);
    }

    /**
     * The path part of a request URI, without the query string. Always starts with "/".
     */
    public static function pathFromUri(string $uri): string
    {
        $path = explode('?', $uri, 2)[0];
        $path = explode('#', $path, 2)[0];

        return str_starts_with($path, '/') ? $path : '/' . $path;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * A single text value from the form body, or null if it is missing or not text.
     */
    public function postString(string $name): ?string
    {
        $value = $this->post[$name] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * A single text value from the query string, or null if it is missing or not text.
     */
    public function queryString(string $name): ?string
    {
        $value = $this->query[$name] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * A cookie's value, or null if the browser did not send it.
     */
    public function cookie(string $name): ?string
    {
        $value = $this->cookies[$name] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * GET and HEAD only read. Everything else changes something and needs a CSRF token.
     */
    public function isSafeMethod(): bool
    {
        return in_array($this->method, ['GET', 'HEAD'], true);
    }
}
