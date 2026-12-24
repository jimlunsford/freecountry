<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Support;

use FreeCountry\App;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Security\Csrf;
use PHPUnit\Framework\Assert;

/**
 * A pretend browser for flow tests. It keeps its session and cookies between requests, adds
 * the CSRF token to every form it posts, and builds a fresh App for each request, the way PHP
 * does in production. It holds every page it opens to the rules for every screen (PageRules).
 */
final class Browser
{
    public ArraySessionStore $session;

    /** @var array<string, string> */
    public array $cookies = [];

    /**
     * @param \Closure(ArraySessionStore): App $makeApp
     */
    public function __construct(
        private readonly \Closure $makeApp,
        public string $ip = '203.0.113.7',
    ) {
        $this->session = new ArraySessionStore();
    }

    /**
     * A new browser with the same cookies but an empty session, like one reopened after the
     * session cookie went away.
     */
    public function reopened(): self
    {
        $browser = new self($this->makeApp, $this->ip);
        $browser->cookies = $this->cookies;

        return $browser;
    }

    public function get(string $uri): Response
    {
        $parts = explode('?', $uri, 2);
        $query = [];
        if (isset($parts[1])) {
            parse_str($parts[1], $query);
        }

        return $this->send(new Request('GET', $parts[0], $query, [], [], $this->cookies, $this->ip));
    }

    /**
     * @param array<string, string> $fields
     */
    public function post(string $path, array $fields = []): Response
    {
        $fields[Csrf::FIELD] = (new Csrf($this->session))->token();

        return $this->send(new Request('POST', $path, [], $fields, [], $this->cookies, $this->ip));
    }

    /**
     * A form posted from another site: no CSRF token, the way a forged form arrives.
     *
     * @param array<string, string> $fields
     */
    public function postForged(string $path, array $fields = []): Response
    {
        return $this->send(new Request('POST', $path, [], $fields, [], $this->cookies, $this->ip));
    }

    private function send(Request $request): Response
    {
        $app = ($this->makeApp)($this->session);
        $response = $app->handle($request);
        $app->afterResponse();
        unset($app);
        // In production PHP ends the request here and the database connection closes. In a
        // test the app and its routes point at each other, so PHP frees the app, and closes
        // its connection, only when it collects reference cycles. Collect now, or open
        // connections pile up past the database server's limit.
        gc_collect_cycles();

        foreach ($response->cookies() as $cookie) {
            if ($cookie->isClear()) {
                unset($this->cookies[$cookie->name]);
            } else {
                $this->cookies[$cookie->name] = $cookie->value;
            }
        }

        if (str_starts_with((string) $response->header('Content-Type'), 'text/html')) {
            Assert::assertSame([], PageRules::problems($request->path, $response->body), sprintf('%s %s breaks a rule for every page.', $request->method, $request->path));
        }

        return $response;
    }
}
