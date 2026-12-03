<?php

declare(strict_types=1);

namespace FreeCountry\Http;

/**
 * A small router. Maps a method and a path to a handler.
 *
 * Paths match exactly. "/patrol" and "/patrol/" are different paths.
 * A segment in braces captures a value: "/player/{name}" matches "/player/sam".
 * Add a pattern after a colon to limit it: "/item/{id:\d+}" only matches digits.
 * HEAD requests use the GET handler.
 */
final class Router
{
    private const PARAM = '#\{([a-z_][a-z0-9_]*)(?::([^{}]+))?\}#i';

    /** @var list<array{method: string, pattern: string, regex: string, handler: \Closure(Request, array<string, string>): Response}> */
    private array $routes = [];

    /**
     * @param callable(Request, array<string, string>): Response $handler
     */
    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    /**
     * @param callable(Request, array<string, string>): Response $handler
     */
    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    /**
     * @param callable(Request, array<string, string>): Response $handler
     */
    public function add(string $method, string $pattern, callable $handler): void
    {
        $method = strtoupper($method);
        if (!str_starts_with($pattern, '/')) {
            throw new \InvalidArgumentException(sprintf('Route "%s" must start with "/".', $pattern));
        }

        foreach ($this->routes as $route) {
            if ($route['method'] === $method && $route['pattern'] === $pattern) {
                throw new \LogicException(sprintf('Route %s %s is already registered.', $method, $pattern));
            }
        }

        $this->routes[] = [
            'method' => $method,
            'pattern' => $pattern,
            'regex' => self::compile($pattern),
            'handler' => $handler(...),
        ];
    }

    public function match(string $method, string $path): RouteMatch
    {
        $method = strtoupper($method);
        $allowed = [];

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $matches) !== 1) {
                continue;
            }

            if ($route['method'] === $method || ($method === 'HEAD' && $route['method'] === 'GET')) {
                $params = [];
                foreach ($matches as $key => $value) {
                    if (is_string($key)) {
                        $params[$key] = rawurldecode($value);
                    }
                }

                return RouteMatch::found($route['handler'], $params);
            }

            $allowed[] = $route['method'];
        }

        if ($allowed === []) {
            return RouteMatch::notFound();
        }

        if (in_array('GET', $allowed, true)) {
            $allowed[] = 'HEAD';
        }

        return RouteMatch::methodNotAllowed(array_values(array_unique($allowed)));
    }

    /**
     * Turn "/player/{name}" into an anchored regular expression with named groups.
     */
    private static function compile(string $pattern): string
    {
        $regex = '';
        $offset = 0;

        if (preg_match_all(self::PARAM, $pattern, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) > 0) {
            foreach ($found as $param) {
                [$whole, $start] = $param[0];
                $name = $param[1][0];
                $constraint = isset($param[2]) ? $param[2][0] : '[^/]+';

                $regex .= preg_quote(substr($pattern, $offset, $start - $offset), '#');
                $regex .= sprintf('(?P<%s>%s)', $name, $constraint);
                $offset = $start + strlen($whole);
            }
        }

        $regex .= preg_quote(substr($pattern, $offset), '#');

        return '#\A' . $regex . '\z#';
    }
}
