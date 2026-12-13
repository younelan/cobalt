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
            return Response::redirect($request->url('/databases'));
        }

        if (!$this->auth->check() && !$isLogin) {
            return Response::redirect($request->url('/login'));
        }

        return $next($request);
    }
}
