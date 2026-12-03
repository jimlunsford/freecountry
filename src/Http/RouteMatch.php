<?php

declare(strict_types=1);

namespace FreeCountry\Http;

/**
 * What the router found for a request: a handler with its path values, or why there is none.
 */
final class RouteMatch
{
    /**
     * @param (\Closure(Request, array<string, string>): Response)|null $handler
     * @param array<string, string> $params Values taken from the path, already URL-decoded.
     * @param list<string> $allowedMethods Set when the path exists but not for this method.
     */
    private function __construct(
        public readonly MatchStatus $status,
        public readonly ?\Closure $handler = null,
        public readonly array $params = [],
        public readonly array $allowedMethods = [],
    ) {
    }

    /**
     * @param \Closure(Request, array<string, string>): Response $handler
     * @param array<string, string> $params
     */
    public static function found(\Closure $handler, array $params): self
    {
        return new self(MatchStatus::Found, $handler, $params);
    }

    public static function notFound(): self
    {
        return new self(MatchStatus::NotFound);
    }

    /**
     * @param list<string> $allowedMethods
     */
    public static function methodNotAllowed(array $allowedMethods): self
    {
        return new self(MatchStatus::MethodNotAllowed, null, [], $allowedMethods);
    }

    /**
     * Run the matched handler.
     */
    public function respond(Request $request): Response
    {
        if ($this->handler === null) {
            throw new \LogicException('This route match has no handler to run.');
        }

        return ($this->handler)($request, $this->params);
    }
}
