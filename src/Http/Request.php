<?php

declare(strict_types=1);

namespace Cobalt\Http;

/**
 * Immutable view of the incoming request, with the deployment base path already stripped.
 */
final class Request
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $server
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly string $basePath = '',
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly array $server = [],
        public readonly bool $prettyUrls = false,
        public readonly array $files = [],
    ) {
    }

    public static function fromGlobals(?string $basePath = null, bool $prettyUrls = false): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? rawurldecode($path) : '/';
        $base = $basePath ?? self::detectBasePath();

        $path = self::stripBase($path, $base);
        $path = self::stripFrontController($path, (string) ($_SERVER['SCRIPT_NAME'] ?? ''), $base);

        return new self($method, $path, $base, $_GET, $_POST, $_SERVER, $prettyUrls, $_FILES);
    }

    /**
     * Used by tests: build a request without touching globals.
     *
     * @param array<string, mixed> $post
     */
    public static function create(
        string $method,
        string $uri,
        array $post = [],
        ?string $basePath = '',
        bool $prettyUrls = false,
    ): self {
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? rawurldecode($path) : '/';
        $base = $basePath ?? '';

        $query = [];
        $queryString = parse_url($uri, PHP_URL_QUERY);

        if (is_string($queryString) && $queryString !== '') {
            parse_str($queryString, $query);
        }

        return new self(strtoupper($method), self::stripBase($path, $base), $base, $query, $post, [], $prettyUrls);
    }

    /**
     * The app may live at the domain root or under a prefix such as /cobalt, where the
     * front controller is reached as /cobalt/index.php.
     */
    public static function detectBasePath(): string
    {
        $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        if ($script === '') {
            return '';
        }

        $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');

        return $dir === '.' ? '' : $dir;
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function isSecure(): bool
    {
        if (($this->server['HTTPS'] ?? '') !== '' && $this->server['HTTPS'] !== 'off') {
            return true;
        }

        return strtolower((string) ($this->server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->post[$key] ?? $this->query[$key] ?? $default;
    }

    /**
     * Absolute-path URL, prefixed with the base path.
     */
    public function url(string $path = '/'): string
    {
        $path = '/' . ltrim($path, '/');

        if ($this->prettyUrls) {
            return $path === '/'
                ? ($this->basePath === '' ? '/' : $this->basePath . '/')
                : $this->basePath . $path;
        }

        return $this->basePath . '/index.php' . ($path === '/' ? '' : $path);
    }

    /**
     * URL for a real file on disk (an asset or a legacy page), without the front controller.
     */
    public function rawPath(string $path = '/'): string
    {
        return $this->basePath . '/' . ltrim($path, '/');
    }

    private static function stripBase(string $path, string $base): string
    {
        if ($base !== '') {
            if ($path === $base) {
                $path = '/';
            } elseif (str_starts_with($path, $base . '/')) {
                $path = substr($path, strlen($base));
            }
        }

        return $path === '' ? '/' : $path;
    }

    /**
     * The front controller can appear in the path: /cobalt/index.php (root) or
     * /cobalt/index.php/databases (PATH_INFO). Either way it is not part of the route.
     */
    private static function stripFrontController(string $path, string $script, string $base): string
    {
        if ($script === '') {
            return $path;
        }

        $scriptPath = ($base !== '' && str_starts_with($script, $base))
            ? substr($script, strlen($base))
            : $script;

        if ($path === $scriptPath) {
            return '/';
        }

        if (str_starts_with($path, $scriptPath . '/')) {
            return substr($path, strlen($scriptPath));
        }

        return $path;
    }
}
