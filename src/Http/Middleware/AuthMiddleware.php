<?php

declare(strict_types=1);

namespace Cobalt\Http\Middleware;

use Cobalt\Http\Auth;
use Cobalt\Http\Request;
use Cobalt\Http\Response;

final class AuthMiddleware
{
    public function __construct(private readonly Auth $auth)
    {
    }

    public function __invoke(Request $request, callable $next): Response
    {
        $isLogin = $request->path === '/login';

        if ($this->auth->check() && $isLogin) {
            return Response::redirect($request->url('/'));
        }

        if (!$this->auth->check() && !$isLogin) {
            return Response::redirect($request->url('/login'));
        }

        if ($this->auth->accountMode() && $this->auth->check() && $this->auth->credentials() === null) {
            $allowed = $request->path === '/connections' || str_starts_with($request->path, '/connections/');

            if (!$allowed) {
                return Response::redirect($request->url('/connections'));
            }
        }

        return $next($request);
    }
}
