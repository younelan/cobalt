<?php

declare(strict_types=1);

namespace Cobalt\Tests\Http;

use Cobalt\Http\Middleware\ThemeMiddleware;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use PHPUnit\Framework\TestCase;

final class ThemeTest extends TestCase
{
    protected function setUp(): void
    {
        $_COOKIE = [];
    }

    public function testNoCookieDefaultsToDark(): void
    {
        $middleware = new ThemeMiddleware();
        $middleware(Request::create('GET', '/'), static fn (): Response => Response::html('ok'));

        self::assertSame('dark', $middleware->current());
    }

    public function testStoredCookieIsUsed(): void
    {
        $_COOKIE[ThemeMiddleware::COOKIE] = 'light';

        $middleware = new ThemeMiddleware();
        $middleware(Request::create('GET', '/'), static fn (): Response => Response::html('ok'));

        self::assertSame('light', $middleware->current());
    }

    public function testToggleRedirectsAndSetsCookie(): void
    {
        $middleware = new ThemeMiddleware();
        $request = new Request('GET', '/table/shop', '', ['theme' => 'light']);

        $response = $middleware($request, static fn (): Response => Response::html('rendered'));

        self::assertSame(302, $response->status());
        self::assertSame('/index.php/table/shop', $response->headers()['Location']);
        self::assertStringContainsString('cobalt_theme=light', $response->headers()['Set-Cookie']);
        self::assertStringContainsString('Path=/', $response->headers()['Set-Cookie']);
    }

    public function testSameThemeDoesNotRedirect(): void
    {
        $_COOKIE[ThemeMiddleware::COOKIE] = 'dark';

        $middleware = new ThemeMiddleware();
        $request = new Request('GET', '/', '', ['theme' => 'dark']);

        $response = $middleware($request, static fn (): Response => Response::html('rendered'));

        self::assertSame(200, $response->status());
        self::assertSame('rendered', $response->body());
    }

    public function testUnknownThemeIsIgnored(): void
    {
        $middleware = new ThemeMiddleware();
        $request = new Request('GET', '/', '', ['theme' => 'neon']);

        $response = $middleware($request, static fn (): Response => Response::html('rendered'));

        self::assertSame(200, $response->status());
        self::assertSame('dark', $middleware->current());
    }
}
