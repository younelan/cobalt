<?php

declare(strict_types=1);

namespace Cobalt\Tests\Http;

use Cobalt\Http\HttpException;
use Cobalt\Http\Middleware\CsrfMiddleware;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function testSafeMethodsPassWithoutToken(): void
    {
        $middleware = new CsrfMiddleware();

        $response = $middleware(Request::create('GET', '/'), static fn (): Response => Response::html('ok'));

        self::assertSame('ok', $response->body());
    }

    public function testPostWithoutTokenIsRejected(): void
    {
        $middleware = new CsrfMiddleware();

        try {
            $middleware(Request::create('POST', '/'), static fn (): Response => Response::html('ok'));
            self::fail('Expected a 403');
        } catch (HttpException $e) {
            self::assertSame(403, $e->status);
        }
    }

    public function testPostWithValidTokenPasses(): void
    {
        $middleware = new CsrfMiddleware();
        $token = $middleware->token();

        $response = $middleware(
            Request::create('POST', '/', ['_token' => $token]),
            static fn (): Response => Response::html('ok'),
        );

        self::assertSame('ok', $response->body());
    }

    public function testTokenIsStableForTheSession(): void
    {
        $middleware = new CsrfMiddleware();

        self::assertSame($middleware->token(), $middleware->token());
        self::assertSame(64, strlen($middleware->token()));
    }

    public function testPostWithWrongTokenIsRejected(): void
    {
        $middleware = new CsrfMiddleware();
        $middleware->token();

        try {
            $middleware(Request::create('POST', '/', ['_token' => str_repeat('a', 64)]), static fn (): Response => Response::html('ok'));
            self::fail('Expected a 403');
        } catch (HttpException $e) {
            self::assertSame(403, $e->status);
        }
    }
}
