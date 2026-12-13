<?php

declare(strict_types=1);

namespace Cobalt;

use Cobalt\Http\Request;
use Cobalt\Http\Response;
use Cobalt\Http\Router;
use Throwable;

final class App
{
    /**
     * @param list<callable(Request, callable): Response> $middleware
     * @param callable(Throwable): Response|null $errorHandler
     */
    public function __construct(
        private readonly Router $router,
        private readonly array $middleware = [],
        private $errorHandler = null,
    ) {
    }

    public function handle(Request $request): Response
    {
        $next = fn (Request $r): Response => $this->router->dispatch($r);

        foreach (array_reverse($this->middleware) as $middleware) {
            $next = static fn (Request $r): Response => $middleware($r, $next);
        }

        try {
            return $next($request);
        } catch (Throwable $e) {
            if ($this->errorHandler !== null) {
                return ($this->errorHandler)($e);
            }

            throw $e;
        }
    }
}
