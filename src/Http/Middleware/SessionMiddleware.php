<?php

declare(strict_types=1);

namespace Cobalt\Http\Middleware;

use Cobalt\Http\Request;
use Cobalt\Http\Response;

final class SessionMiddleware
{
    public function __construct(private readonly string $name = 'cobalt_ssid')
    {
    }

    public function __invoke(Request $request, callable $next): Response
    {
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
            session_name($this->name);
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => $request->basePath === '' ? '/' : $request->basePath . '/',
                'httponly' => true,
                'samesite' => 'Lax',
                'secure' => $request->isSecure(),
            ]);
            session_start();
        }

        return $next($request);
    }
}
