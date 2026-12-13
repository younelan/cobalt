<?php

declare(strict_types=1);

namespace Cobalt\Http\Middleware;

use Cobalt\Http\HttpException;
use Cobalt\Http\Request;
use Cobalt\Http\Response;

/**
 * Rejects unsafe requests that do not carry the session token.
 */
final class CsrfMiddleware
{
    public const FIELD = '_token';
    public const HEADER = 'HTTP_X_CSRF_TOKEN';

    public function fieldName(): string
    {
        return self::FIELD;
    }

    public function token(): string
    {
        if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['_csrf'];
    }

    public function __invoke(Request $request, callable $next): Response
    {
        if (!in_array($request->method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            $sent = $request->post[self::FIELD] ?? $request->server[self::HEADER] ?? '';

            if (!is_string($sent) || !hash_equals($this->token(), $sent)) {
                // 403 rather than the Laravel-style 419: Apache turns unknown status
                // codes into a 500, and 403 is the accurate standard code anyway.
                throw new HttpException(403, 'CSRF token mismatch');
            }
        }

        return $next($request);
    }
}
