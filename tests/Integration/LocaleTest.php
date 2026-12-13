<?php

declare(strict_types=1);

namespace Cobalt\Tests\Integration;

use Cobalt\App;
use Cobalt\Http\Request;
use PHPUnit\Framework\TestCase;

final class LocaleTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        $_COOKIE = [];
    }

    public function testLanguageLinkSetsTheCookieAndRedirects(): void
    {
        $response = $this->app()->handle(Request::create('GET', '/login?lang=fr'));

        self::assertSame(302, $response->status());
        self::assertSame('/index.php/login', $response->headers()['Location']);
        self::assertStringContainsString('cobalt_locale=fr', $response->headers()['Set-Cookie'] ?? '');
    }

    public function testFrenchAndArabicTranslatedLogin(): void
    {
        $_COOKIE['cobalt_locale'] = 'fr';
        $french = $this->app()->handle(Request::create('GET', '/login'));
        self::assertSame(200, $french->status());
        self::assertStringContainsString('Hôte', $french->body());
        self::assertStringContainsString('Connexion', $french->body());

        $_COOKIE['cobalt_locale'] = 'ar';
        $arabic = $this->app()->handle(Request::create('GET', '/login'));
        self::assertSame(200, $arabic->status());
        self::assertStringContainsString('كلمة المرور', $arabic->body());

        $_COOKIE = [];
        $english = $this->app()->handle(Request::create('GET', '/login'));
        self::assertStringContainsString('Host', $english->body());
    }

    public function testSwitcherIsRendered(): void
    {
        $response = $this->app()->handle(Request::create('GET', '/login'));

        self::assertStringContainsString('Français', $response->body());
        self::assertStringContainsString('?lang=ar', $response->body());
    }

    private function app(): App
    {
        /** @var array<string, mixed> $config */
        $config = require dirname(__DIR__, 2) . '/config/config.php';
        $config['debug'] = true;

        /** @var callable(Request, array<string, mixed>): App $factory */
        $factory = require dirname(__DIR__, 2) . '/src/bootstrap.php';

        return $factory(Request::create('GET', '/'), $config);
    }
}
