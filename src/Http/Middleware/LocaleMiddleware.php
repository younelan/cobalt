<?php

declare(strict_types=1);

namespace Cobalt\Http\Middleware;

use Cobalt\Http\Request;
use Cobalt\Http\Response;
use Cobalt\I18n\Translator;

/**
 * Keeps the interface language in a cookie; ?lang=xx switches and redirects back to the same path.
 */
final class LocaleMiddleware
{
    public const COOKIE = 'cobalt_locale';

    public const LANGUAGES = [
        'en' => 'English',
        'fr' => 'Français',
        'es' => 'Español',
        'de' => 'Deutsch',
        'pt' => 'Português',
        'ar' => 'العربية',
        'ja' => '日本語',
        'hi' => 'हिन्दी',
        'zh' => '中文',
    ];

    private string $locale = 'en';

    private ?Translator $translator = null;

    public function __construct(private readonly string $directory)
    {
    }

    public function current(): string
    {
        return $this->locale;
    }

    public function translator(): Translator
    {
        return $this->translator ??= Translator::fromDirectory($this->directory, $this->locale);
    }

    /**
     * @return array<string, string>
     */
    public static function languages(): array
    {
        return self::LANGUAGES;
    }

    public function __invoke(Request $request, callable $next): Response
    {
        $stored = $_COOKIE[self::COOKIE] ?? null;
        $this->locale = is_string($stored) && isset(self::LANGUAGES[$stored]) ? $stored : 'en';

        $requested = $request->input('lang');

        if (is_string($requested) && isset(self::LANGUAGES[$requested]) && $requested !== $this->locale) {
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
