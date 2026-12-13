<?php

declare(strict_types=1);

namespace Cobalt\Tests\Integration;

use Cobalt\App;
use Cobalt\Http\Request;
use PHPUnit\Framework\TestCase;

final class LoginFlowTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = ['_csrf' => 'tok'];
        $_COOKIE = [];
    }

    public function testPostgresHostWithoutPortReachesPostgres(): void
    {
        $response = $this->app()->handle(Request::create('POST', '/login', [
            '_token' => 'tok',
            'driver' => 'pgsql',
            'host' => 'localhost',
            'username' => 'youness',
            'password' => '',
            'database' => 'postgres',
        ]));

        self::assertSame(302, $response->status());
        self::assertSame('/index.php', $response->headers()['Location']);
    }

    public function testFailureKeepsEngineDatabaseAndAttemptDetails(): void
    {
        $response = $this->app()->handle(Request::create('POST', '/login', [
            '_token' => 'tok',
            'driver' => 'pgsql',
            'host' => '127.0.0.1:59999',
            'username' => 'youness',
            'password' => '',
            'database' => 'shop',
        ]));

        self::assertSame(422, $response->status());
        $body = $response->body();
        self::assertStringContainsString('value="pgsql" selected', $body);
        self::assertStringContainsString('value="shop"', $body);
        self::assertStringContainsString('PostgreSQL at 127.0.0.1:59999', $body);
        self::assertStringContainsString('cobalt_login_driver=pgsql', $response->headers()['Set-Cookie'] ?? '');
    }

    public function testEngineIsRememberedFromTheCookie(): void
    {
        $_COOKIE['cobalt_login_driver'] = 'pgsql';

        $response = $this->app()->handle(Request::create('GET', '/login'));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('value="pgsql" selected', $response->body());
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
