<?php

declare(strict_types=1);

namespace Cobalt\Http;

final class Router
{
    /**
     * @var list<array{methods: list<string>, pattern: string, regex: string, handler: callable}>
     */
    private array $routes = [];

    /**
     * @param list<string> $methods
     */
    public function add(array $methods, string $pattern, callable $handler): void
    {
        $this->routes[] = [
            'methods' => array_map('strtoupper', $methods),
            'pattern' => $pattern,
            'regex' => self::compile($pattern),
            'handler' => $handler,
        ];
    }

    public function get(string $pattern, callable $handler): void
    {
        $this->add(['GET'], $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add(['POST'], $pattern, $handler);
    }

    /**
     * @param list<string> $methods
     */
    public function any(array $methods, string $pattern, callable $handler): void
    {
        $this->add($methods, $pattern, $handler);
    }

    public function dispatch(Request $request): Response
    {
        $pathMatched = false;

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $request->path, $matches) !== 1) {
                continue;
            }

            $pathMatched = true;

            if (in_array($request->method, $route['methods'], true)) {
                $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);

                return ($route['handler'])($request, $params);
            }
        }

        throw $pathMatched ? new HttpException(405) : new HttpException(404);
    }

    private static function compile(string $pattern): string
    {
        $normalised = '/' . trim($pattern, '/');

        if ($normalised === '/') {
            return '#^/?$#u';
        }

        $segments = explode('/', trim($normalised, '/'));
        $compiled = [];

        foreach ($segments as $segment) {
            if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)\}$/', $segment, $m) === 1) {
                $compiled[] = '(?P<' . $m[1] . '>[^/]+)';
                continue;
            }

            $compiled[] = preg_quote($segment, '#');
        }

        return '#^/' . implode('/', $compiled) . '/?$#u';
    }
}
