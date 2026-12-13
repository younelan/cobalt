<?php

declare(strict_types=1);

namespace Cobalt\Tests\Functional;

use Cobalt\App;
use Cobalt\Http\Request;
use PHPUnit\Framework\TestCase;

final class LoginTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        $_COOKIE = [];
    }

    public function testEmptyFieldsShowValidationError(): void
    {
        $_SESSION['_csrf'] = 'tok';

        $response = $this->app()->handle(Request::create('POST', '/login', [
            '_token' => 'tok',
            'host' => '',
            'username' => '',
            'password' => '',
        ]));

        self::assertSame(422, $response->status());
        self::assertStringContainsString('Host and username are required.', $response->body());
    }

    public function testAuthenticatedUserIsRedirectedAwayFromLogin(): void
    {
        $this->authenticate();

        $response = $this->app()->handle(Request::create('GET', '/login'));

        self::assertSame(302, $response->status());
        self::assertSame('/index.php/databases', $response->headers()['Location']);
    }

    public function testLogoutClearsSessionAndRedirects(): void
    {
        $this->authenticate();
        $_SESSION['_csrf'] = 'tok';

        $response = $this->app()->handle(Request::create('POST', '/logout', ['_token' => 'tok']));

        self::assertSame(302, $response->status());
        self::assertSame('/index.php/login', $response->headers()['Location']);
        self::assertArrayNotHasKey('cobalt_credentials', $_SESSION);
    }

    public function testLoginPageCarriesTheThemeToggle(): void
    {
        $response = $this->app()->handle(Request::create('GET', '/login'));

        self::assertStringContainsString('?theme=light', $response->body());
    }

    private function app(): App
    {
        /** @var array<string, mixed> $config */
        $config = require dirname(__DIR__, 2) . '/config/config.php';
        $config['debug'] = true;

        /** @var callable(Request, array<string, mixed>): App $factory */
        $factory = require dirname(__DIR__, 2) . '/src/bootstrap.php';

        return $factory(Request::create('GET', '/login'), $config);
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
