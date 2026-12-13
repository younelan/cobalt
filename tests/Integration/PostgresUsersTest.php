<?php

declare(strict_types=1);

namespace Cobalt\Tests\Integration;

use Cobalt\App;
use Cobalt\Db\ConnectionFailed;
use Cobalt\Db\Credentials;
use Cobalt\Db\ServerConnection;
use Cobalt\Http\Request;
use PHPUnit\Framework\TestCase;

final class PostgresUsersTest extends TestCase
{
    private Credentials $credentials;
    private string $name = '';

    protected function setUp(): void
    {
        $_SESSION = ['_csrf' => 'tok'];
        $_COOKIE = [];
        $this->name = 'cobalt_role_' . bin2hex(random_bytes(4));
        $this->credentials = new Credentials(
            (string) (getenv('COBALT_TEST_PG_HOST') ?: '127.0.0.1'),
            (int) (getenv('COBALT_TEST_PG_PORT') ?: 5432),
            (string) (getenv('COBALT_TEST_PG_USER') ?: 'youness'),
            (string) (getenv('COBALT_TEST_PG_PASSWORD') ?: ''),
            'pgsql',
            (string) (getenv('COBALT_TEST_PG_DATABASE') ?: 'postgres'),
        );

        try {
            ServerConnection::open($this->credentials);
        } catch (ConnectionFailed $failed) {
            self::markTestSkipped('No PostgreSQL for integration tests: ' . $failed->getMessage());
        }

        $_SESSION['cobalt_credentials'] = $this->credentials->toSession();
    }

    protected function tearDown(): void
    {
        try {
            $admin = ServerConnection::open($this->credentials)->userAdmin();
            $admin->revokeDatabase($this->name, null, $this->credentials->database ?? 'postgres', ['CONNECT']);
            $admin->drop($this->name, null);
        } catch (\Throwable) {
            // Already gone.
        }
    }

    public function testAdminCreatesAttributesAndDatabaseGrants(): void
    {
        $admin = ServerConnection::open($this->credentials)->userAdmin();
        $admin->create($this->name, null, 'Passw0rd!123');

        self::assertContains($this->name, array_column($admin->users(), 'name'));
        self::assertTrue($admin->attributes($this->name)['LOGIN']);

        $admin->grantDatabase($this->name, null, 'postgres', ['CONNECT']);
        self::assertTrue($admin->databaseMatrix($this->name)['postgres']['CONNECT']);

        $admin->grantServer($this->name, null, ['CREATEDB']);
        self::assertTrue($admin->attributes($this->name)['CREATEDB']);

        $admin->revokeServer($this->name, null, ['CREATEDB']);
        $admin->revokeDatabase($this->name, null, 'postgres', ['CONNECT']);
        $admin->drop($this->name, null);

        self::assertNotContains($this->name, array_column($admin->users(), 'name'));
    }

    public function testUserPagesCreateAndDropARole(): void
    {
        $created = $this->app()->handle(Request::create('POST', '/users', [
            '_token' => 'tok',
            'name' => $this->name,
            'password' => 'Passw0rd!123',
        ]));

        self::assertSame(302, $created->status());

        $show = $this->app()->handle(Request::create('GET', '/users/' . $this->name));
        self::assertSame(200, $show->status());
        self::assertStringContainsString('Server access', $show->body());
        self::assertStringContainsString('Database access', $show->body());

        $admin = ServerConnection::open($this->credentials)->userAdmin();
        $admin->grantDatabase($this->name, null, 'postgres', ['CONNECT']);

        $dropped = $this->app()->handle(Request::create('POST', '/users/' . $this->name . '/drop', [
            '_token' => 'tok',
        ]));
        self::assertSame(302, $dropped->status());
        self::assertNotContains($this->name, array_column(
            ServerConnection::open($this->credentials)->userAdmin()->users(),
            'name',
        ));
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
