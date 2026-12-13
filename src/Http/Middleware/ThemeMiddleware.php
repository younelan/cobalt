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
    public const PALETTE_COOKIE = 'cobalt_palette';

    private const ALLOWED = ['dark', 'light'];

    private const PALETTES = [
        'blue' => 'Blue',
        'red' => 'Red',
        'green' => 'Green',
        'coffee' => 'Coffee',
        'violet' => 'Violet',
        'teal' => 'Teal',
    ];

    private ?string $theme = null;

    private string $palette = 'blue';

    public function current(): ?string
    {
        return $this->theme;
    }

    public function palette(): string
    {
        return $this->palette;
    }

    /**
     * @return array<string, string>
     */
    public static function palettes(): array
    {
        return self::PALETTES;
    }

    public function __invoke(Request $request, callable $next): Response
    {
        $stored = $_COOKIE[self::COOKIE] ?? null;
        $this->theme = is_string($stored) && in_array($stored, self::ALLOWED, true) ? $stored : null;

        $storedPalette = $_COOKIE[self::PALETTE_COOKIE] ?? null;
        $this->palette = is_string($storedPalette) && isset(self::PALETTES[$storedPalette]) ? $storedPalette : 'blue';

        $requested = $request->input('theme');
        $path = $request->path;

        if (is_string($requested) && in_array($requested, self::ALLOWED, true) && $requested !== $this->theme) {
            return Response::redirect($request->url($path))->withCookie(
                self::COOKIE,
                $requested,
                time() + 60 * 60 * 24 * 365,
                $request->basePath === '' ? '/' : $request->basePath,
            );
        }

        $requestedPalette = $request->input('palette');

        if (is_string($requestedPalette) && isset(self::PALETTES[$requestedPalette]) && $requestedPalette !== $this->palette) {
            return Response::redirect($request->url($path))->withCookie(
                self::PALETTE_COOKIE,
                $requestedPalette,
                time() + 60 * 60 * 24 * 365,
                $request->basePath === '' ? '/' : $request->basePath,
            );
        }

        return $next($request);
    }
}
