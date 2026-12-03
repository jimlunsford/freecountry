<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Support;

use FreeCountry\Http\HttpClient;
use FreeCountry\Http\HttpException;

/**
 * An HTTP client that never touches the network. It answers with a set body, or fails,
 * and keeps every request so tests can check what would have been sent.
 */
final class FakeHttpClient implements HttpClient
{
    /** @var list<array{url: string, headers: list<string>}> */
    public array $requests = [];

    public function __construct(
        public string $body = '',
        public int $status = 200,
        public bool $fail = false,
    ) {
    }

    /**
     * A client that answers every Pwned Passwords range with only padding: nothing breached.
     */
    public static function clean(): self
    {
        return new self("0000000000000000000000000000000000A:0\r\n");
    }

    public function get(string $url, array $headers, int $timeoutSeconds): array
    {
        $this->requests[] = ['url' => $url, 'headers' => $headers];

        if ($this->fail) {
            throw new HttpException('Could not connect.');
        }

        return ['status' => $this->status, 'body' => $this->body];
    }
}
