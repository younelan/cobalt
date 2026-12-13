<?php

declare(strict_types=1);

namespace Cobalt\Tests\Functional;

use Cobalt\App;
use Cobalt\Http\Request;
use PHPUnit\Framework\TestCase;

final class AppTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        $_COOKIE = [];
    }

    public function testHomeRendersThroughTwig(): void
    {
        $response = $this->app('GET', '/')->handle(Request::create('GET', '/'));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('<!doctype html>', $response->body());
        self::assertStringContainsString('CSRF round-trip', $response->body());
        self::assertStringContainsString('assets/app.css', $response->body());
    }

    public function testUnknownRouteRenders404Page(): void
    {
        $response = $this->app('GET', '/nope')->handle(Request::create('GET', '/nope'));

        self::assertSame(404, $response->status());
        self::assertStringContainsString('404', $response->body());
        self::assertStringContainsString('Page not found', $response->body());
    }

    public function testPostWithoutTokenRenders419(): void
    {
        $response = $this->app('POST', '/')->handle(Request::create('POST', '/'));

        self::assertSame(419, $response->status());
        self::assertStringContainsString('CSRF', $response->body());
    }

    public function testPostWithTokenIsAccepted(): void
    {
        $_SESSION = ['_csrf' => 'test-token'];
        $response = $this->app('POST', '/')->handle(Request::create('POST', '/', ['_token' => 'test-token']));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Token accepted', $response->body());
    }

    public function testAppMountedUnderSubdirectory(): void
    {
        $request = Request::create('GET', '/cobalt/', [], '/cobalt');
        $response = $this->app('GET', '/cobalt/', '/cobalt')->handle($request);

        self::assertSame(200, $response->status());
        self::assertStringContainsString('data-base="/cobalt"', $response->body());
        self::assertStringContainsString('href="/cobalt/index.php"', $response->body());
    }

    public function testNoThemeAttributeWithoutACookie(): void
    {
        $response = $this->app('GET', '/')->handle(Request::create('GET', '/'));

        self::assertStringNotContainsString('data-theme', $response->body());
        self::assertStringContainsString('?theme=light', $response->body());
    }

    public function testStoredThemeIsRendered(): void
    {
        $_COOKIE['cobalt_theme'] = 'light';

        $response = $this->app('GET', '/')->handle(Request::create('GET', '/'));

        self::assertStringContainsString('data-theme="light"', $response->body());
        self::assertStringContainsString('?theme=dark', $response->body());
    }

    private function app(string $method, string $uri, ?string $basePath = ''): App
    {
        /** @var array<string, mixed> $config */
        $config = require dirname(__DIR__, 2) . '/config/config.php';
        $config['debug'] = true;

        /** @var callable(Request, array<string, mixed>): App $factory */
        $factory = require dirname(__DIR__, 2) . '/src/bootstrap.php';

        return $factory(Request::create($method, $uri, [], $basePath), $config);
    }
}
