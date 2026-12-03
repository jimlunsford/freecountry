<?php

declare(strict_types=1);

namespace FreeCountry\Http;

/**
 * Makes outgoing HTTPS requests. The game makes only one kind: the Pwned Passwords check.
 * Tests use a fake.
 */
interface HttpClient
{
    /**
     * @param list<string> $headers Lines like "User-Agent: FreeCountry".
     * @return array{status: int, body: string}
     * @throws HttpException When no answer arrives: no network, a timeout or a TLS failure.
     */
    public function get(string $url, array $headers, int $timeoutSeconds): array;
}
