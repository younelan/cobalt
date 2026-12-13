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

    public function testUnauthenticatedRequestRedirectsToLogin(): void
    {
        $response = $this->app()->handle(Request::create('GET', '/'));

        self::assertSame(302, $response->status());
        self::assertSame('/index.php/login', $response->headers()['Location']);
    }

    public function testLoginPageRendersThroughTwig(): void
    {
        $response = $this->app()->handle(Request::create('GET', '/login'));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('<!doctype html>', $response->body());
        self::assertStringContainsString('name="host"', $response->body());
        self::assertStringContainsString('name="_token"', $response->body());
        self::assertStringContainsString('assets/app.css', $response->body());
    }

    public function testSubdirectoryMountRedirectsUnderPrefix(): void
    {
        $response = $this->app('/cobalt')->handle(Request::create('GET', '/cobalt/', [], '/cobalt'));

        self::assertSame(302, $response->status());
        self::assertSame('/cobalt/index.php/login', $response->headers()['Location']);
    }

    public function testUnknownRouteForAuthenticatedUserRenders404(): void
    {
        $this->authenticate();

        $response = $this->app()->handle(Request::create('GET', '/nope'));

        self::assertSame(404, $response->status());
        self::assertStringContainsString('404', $response->body());
        self::assertStringContainsString('Page not found', $response->body());
    }

    public function testPostWithoutTokenIsRejected(): void
    {
        $response = $this->app()->handle(Request::create('POST', '/login'));

        self::assertSame(403, $response->status());
        self::assertStringContainsString('CSRF', $response->body());
    }

    public function testNoThemeAttributeWithoutACookie(): void
    {
        $response = $this->app()->handle(Request::create('GET', '/login'));

        self::assertStringNotContainsString('data-theme', $response->body());
        self::assertStringContainsString('?theme=light', $response->body());
    }

    public function testStoredThemeIsRendered(): void
    {
        $_COOKIE['cobalt_theme'] = 'light';

        $response = $this->app()->handle(Request::create('GET', '/login'));

        self::assertStringContainsString('data-theme="light"', $response->body());
        self::assertStringContainsString('?theme=dark', $response->body());
    }

    public function testCompareRouteRedirectsToTheClassicTool(): void
    {
        $this->authenticate();

        $response = $this->app()->handle(Request::create('GET', '/compare'));

        self::assertSame(302, $response->status());
        self::assertSame('/public/welcome.php', $response->headers()['Location']);
    }

    private function app(string $basePath = ''): App
    {
        /** @var array<string, mixed> $config */
        $config = require dirname(__DIR__, 2) . '/config/config.php';
        $config['debug'] = true;

        /** @var callable(Request, array<string, mixed>): App $factory */
        $factory = require dirname(__DIR__, 2) . '/src/bootstrap.php';

        return $factory(Request::create('GET', '/', [], $basePath), $config);
    }

    private function authenticate(): void
    {
        $_SESSION['cobalt_credentials'] = [
            'host' => 'localhost',
            'port' => 3306,
            'username' => 'root',
            'password' => '',
        ];
    }
}
