<?php

declare(strict_types=1);

namespace FreeCountry\Http;

/**
 * One outgoing HTTP response. Immutable: the with*() methods return a copy.
 */
final class Response
{
    /** @var array<string, string> Keyed by lowercase name. Each entry keeps the name as written. */
    private array $headers = [];

    /** @var array<string, string> */
    private array $headerNames = [];

    /** @var array<string, Cookie> Keyed by cookie name, so the last word on a cookie wins. */
    private array $cookies = [];

    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly string $body = '',
        public readonly int $status = 200,
        array $headers = [],
    ) {
        foreach ($headers as $name => $value) {
            $this->setHeader($name, $value);
        }
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function text(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /**
     * Redirect after a form post. 303 tells the browser to follow up with a GET.
     */
    public static function redirect(string $location, int $status = 303): self
    {
        return new self('', $status, ['Location' => $location]);
    }

    public function withHeader(string $name, string $value): self
    {
        $copy = clone $this;
        $copy->setHeader($name, $value);

        return $copy;
    }

    public function withCookie(Cookie $cookie): self
    {
        $copy = clone $this;
        $copy->cookies[$cookie->name] = $cookie;

        return $copy;
    }

    /**
     * @return list<Cookie>
     */
    public function cookies(): array
    {
        return array_values($this->cookies);
    }

    public function cookie(string $name): ?Cookie
    {
        return $this->cookies[$name] ?? null;
    }

    /**
     * Add a header only if the response does not already set it.
     */
    public function withDefaultHeader(string $name, string $value): self
    {
        return $this->header($name) === null ? $this->withHeader($name, $value) : $this;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * @return array<string, string> Header names as written, mapped to values.
     */
    public function headers(): array
    {
        $out = [];
        foreach ($this->headers as $key => $value) {
            $out[$this->headerNames[$key]] = $value;
        }

        return $out;
    }

    /**
     * Send the status, headers, cookies and (unless this answers a HEAD request) the body.
     */
    public function send(bool $withBody = true): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            header_remove('X-Powered-By');
            foreach ($this->headers() as $name => $value) {
                header($name . ': ' . $value, true);
            }
            foreach ($this->cookies as $cookie) {
                header('Set-Cookie: ' . $cookie->header(), false);
            }
        }

        if ($withBody) {
            echo $this->body;
        }
    }

    private function setHeader(string $name, string $value): void
    {
        if (preg_match('/[\r\n]/', $name . $value) === 1) {
            throw new \InvalidArgumentException('Header names and values cannot contain line breaks.');
        }

        $key = strtolower($name);
        $this->headers[$key] = $value;
        $this->headerNames[$key] = $name;
    }
}
