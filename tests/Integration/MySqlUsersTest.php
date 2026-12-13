<?php

declare(strict_types=1);

namespace Cobalt\Tests\Integration;

use Cobalt\App;
use Cobalt\Db\ConnectionFailed;
use Cobalt\Db\Credentials;
use Cobalt\Db\ServerConnection;
use Cobalt\Http\Request;
use PDO;
use PHPUnit\Framework\TestCase;

final class MySqlUsersTest extends TestCase
{
    private string $name = '';
    private ?PDO $pdo = null;

    protected function setUp(): void
    {
        $_SESSION = ['_csrf' => 'tok'];
        $_COOKIE = [];
        $this->name = 'cobalt_t_' . bin2hex(random_bytes(4));

        try {
            $server = ServerConnection::open($this->credentials());
            $this->pdo = $server->pdo();
        } catch (ConnectionFailed $failed) {
            self::markTestSkipped('No MySQL for integration tests: ' . $failed->getMessage());
        }

        $_SESSION['cobalt_credentials'] = $this->credentials()->toSession();
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null) {
            $this->pdo->exec("DROP USER IF EXISTS '" . $this->name . "'@'127.0.0.1'");
        }
    }

    public function testAdminCreatesGrantsAndDropsAUser(): void
    {
        $admin = ServerConnection::open($this->credentials())->userAdmin();
        $admin->create($this->name, '127.0.0.1', 'Passw0rd!123');

        self::assertContains($this->name, array_column($admin->users(), 'name'));
        self::assertStringContainsString('USAGE', implode("\n", $admin->grants($this->name, '127.0.0.1')));

        $admin->grantServer($this->name, '127.0.0.1', ['SELECT']);
        self::assertStringContainsString('SELECT', implode("\n", $admin->grants($this->name, '127.0.0.1')));

        $admin->grantDatabase($this->name, '127.0.0.1', 'mysql', ['SELECT']);
        self::assertStringContainsString('mysql', implode("\n", $admin->grants($this->name, '127.0.0.1')));

        $admin->revokeDatabase($this->name, '127.0.0.1', 'mysql', ['SELECT']);
        $admin->revokeServer($this->name, '127.0.0.1', ['SELECT']);
        $admin->drop($this->name, '127.0.0.1');

        self::assertNotContains($this->name, array_column($admin->users(), 'name'));
    }

    public function testUserPagesCreateAndDrop(): void
    {
        $created = $this->app()->handle(Request::create('POST', '/users', [
            '_token' => 'tok',
            'name' => $this->name,
            'host' => '127.0.0.1',
            'password' => 'Passw0rd!123',
        ]));

        self::assertSame(302, $created->status());
        self::assertStringContainsString('/users/' . $this->name, $created->headers()['Location']);

        $show = $this->app()->handle(Request::create('GET', '/users/' . $this->name . '?host=127.0.0.1'));
        self::assertSame(200, $show->status());
        self::assertStringContainsString('Server access', $show->body());
        self::assertStringContainsString('Database access', $show->body());

        $index = $this->app()->handle(Request::create('GET', '/users'));
        self::assertSame(200, $index->status());
        self::assertStringContainsString($this->name, $index->body());

        $dropped = $this->app()->handle(Request::create(
            'POST',
            '/users/' . $this->name . '/drop?host=127.0.0.1',
            ['_token' => 'tok'],
        ));
        self::assertSame(302, $dropped->status());
        self::assertNotContains($this->name, array_column(
            ServerConnection::open($this->credentials())->userAdmin()->users(),
            'name',
        ));
    }

    private function credentials(): Credentials
    {
        return new Credentials(
            (string) (getenv('COBALT_TEST_HOST') ?: '127.0.0.1'),
            (int) (getenv('COBALT_TEST_PORT') ?: 3306),
            (string) (getenv('COBALT_TEST_USER') ?: 'root'),
            (string) (getenv('COBALT_TEST_PASSWORD') ?: ''),
            'mysql',
        );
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
