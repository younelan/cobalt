<?php

declare(strict_types=1);

namespace Cobalt\Http\Middleware;

use Cobalt\Http\Request;
use Cobalt\Http\Response;

/**
 * Remembers an explicit light/dark choice in a cookie. Until one is made, the page follows
 * the operating system preference through CSS (data-theme is simply absent).
 */
final class ThemeMiddleware
{
    public const COOKIE = 'cobalt_theme';

    private const ALLOWED = ['dark', 'light'];

    private ?string $theme = null;

    public function current(): ?string
    {
        return $this->theme;
    }

    public function __invoke(Request $request, callable $next): Response
    {
        $stored = $_COOKIE[self::COOKIE] ?? null;
        $this->theme = is_string($stored) && in_array($stored, self::ALLOWED, true) ? $stored : null;

        $requested = $request->input('theme');

        if (is_string($requested) && in_array($requested, self::ALLOWED, true) && $requested !== $this->theme) {
            return Response::redirect($request->url($request->path))->withCookie(
                self::COOKIE,
                $requested,
                time() + 60 * 60 * 24 * 365,
                $request->basePath === '' ? '/' : $request->basePath,
            );
        }

        return $next($request);
    }
}
