<?php

declare(strict_types=1);

namespace Cobalt\Tests\Integration;

use Cobalt\App;
use Cobalt\Db\ConnectionFailed;
use Cobalt\Db\Credentials;
use Cobalt\Db\ServerConnection;
use Cobalt\Db\Users\PrivilegeTarget;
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
            $this->pdo = ServerConnection::open($this->credentials())->pdo();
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

    public function testPrivilegeMatricesReflectAndChangeGrants(): void
    {
        $admin = ServerConnection::open($this->credentials())->userAdmin();
        $admin->create($this->name, '127.0.0.1', 'Passw0rd!123');

        $privileges = $admin->privileges($this->name, '127.0.0.1', 'mysql');
        self::assertFalse($privileges->global['SELECT']);

        $admin->grant($this->name, '127.0.0.1', PrivilegeTarget::global(), 'SELECT');
        $admin->grant($this->name, '127.0.0.1', PrivilegeTarget::database('mysql'), 'SELECT');
        $admin->grant($this->name, '127.0.0.1', PrivilegeTarget::table('mysql', null, 'user'), 'SELECT');
        $admin->grant($this->name, '127.0.0.1', PrivilegeTarget::column('mysql', null, 'user', 'Host'), 'SELECT');

        $privileges = $admin->privileges($this->name, '127.0.0.1', 'mysql');
        self::assertTrue($privileges->global['SELECT']);
        self::assertTrue($privileges->databasePrivileges('mysql')['SELECT']);
        self::assertTrue($privileges->tablePrivileges('mysql', null, 'user')['SELECT']);
        self::assertNotEmpty($privileges->columns);

        $admin->revoke($this->name, '127.0.0.1', PrivilegeTarget::column('mysql', null, 'user', 'Host'), 'SELECT');
        $admin->revoke($this->name, '127.0.0.1', PrivilegeTarget::table('mysql', null, 'user'), 'SELECT');
        $admin->revoke($this->name, '127.0.0.1', PrivilegeTarget::database('mysql'), 'SELECT');
        $admin->revoke($this->name, '127.0.0.1', PrivilegeTarget::global(), 'SELECT');

        self::assertFalse($admin->privileges($this->name, '127.0.0.1')->global['SELECT']);
    }

    public function testAccountSettingsAndPassword(): void
    {
        $admin = ServerConnection::open($this->credentials())->userAdmin();
        $admin->create($this->name, '127.0.0.1', 'Passw0rd!123');
        $admin->updateAccount($this->name, '127.0.0.1', [
            'locked' => true,
            'max_queries' => 100,
            'max_updates' => 200,
            'max_connections' => 10,
            'max_user_connections' => 5,
        ]);

        self::assertSame('Y', $admin->accountInfo($this->name, '127.0.0.1')['Account locked']);
        self::assertSame('100', $admin->accountInfo($this->name, '127.0.0.1')['Max queries/hour']);

        $admin->updateAccount($this->name, '127.0.0.1', ['locked' => false]);
        $admin->changePassword($this->name, '127.0.0.1', 'N3wPassw0rd!');
        self::assertSame('N', $admin->accountInfo($this->name, '127.0.0.1')['Account locked']);
    }

    public function testCreateWithInitialPrivilegesAndADatabase(): void
    {
        $database = 'cobalt_db_' . bin2hex(random_bytes(4));

        try {
            $created = $this->app()->handle(Request::create('POST', '/users', [
                '_token' => 'tok',
                'name' => $this->name,
                'host' => '127.0.0.1',
                'password' => 'Passw0rd!123',
                'global' => ['SELECT'],
                'create_database' => '1',
                'database_name' => $database,
            ]));

            self::assertSame(302, $created->status());
            self::assertContains($database, array_map(
                'strval',
                $this->pdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN),
            ));

            $admin = ServerConnection::open($this->credentials())->userAdmin();
            $privileges = $admin->privileges($this->name, '127.0.0.1');
            self::assertTrue($privileges->global['SELECT']);
            self::assertTrue($privileges->databasePrivileges($database)['SELECT']);
        } finally {
            $this->pdo?->exec('DROP DATABASE IF EXISTS `' . $database . '`');
        }
    }

    public function testRenameChangesTheAccount(): void
    {
        $admin = ServerConnection::open($this->credentials())->userAdmin();
        $admin->create($this->name, '127.0.0.1', 'Passw0rd!123');
        $renamed = $this->name . '_r';

        try {
            $admin->rename($this->name, '127.0.0.1', $renamed, 'localhost');
            $names = array_map(
                static fn (array $user): string => $user['name'] . '@' . $user['host'],
                $admin->users(),
            );

            self::assertContains($renamed . '@localhost', $names);
            self::assertNotContains($this->name . '@127.0.0.1', $names);
        } finally {
            $this->pdo?->exec("DROP USER IF EXISTS '" . $renamed . "'@'localhost'");
        }
    }

    public function testRolesAdminOptionDefaultRoleAndSsl(): void
    {
        $admin = ServerConnection::open($this->credentials())->userAdmin();
        $role = $this->name . '_role';

        try {
            $admin->createRole($role, '%');
            $admin->create($this->name, '127.0.0.1', 'Passw0rd!123');
            $admin->grantRole($this->name, '127.0.0.1', $role, true);

            $entries = $admin->privileges($this->name, '127.0.0.1')->roles;
            self::assertSame($role, $entries[0]['role']);
            self::assertTrue($entries[0]['admin']);
            self::assertFalse($entries[0]['default']);

            $admin->setDefaultRole($this->name, '127.0.0.1', $role);
            self::assertTrue($admin->privileges($this->name, '127.0.0.1')->roles[0]['default']);

            $admin->revokeRoleAdmin($this->name, '127.0.0.1', $role);
            self::assertFalse($admin->privileges($this->name, '127.0.0.1')->roles[0]['admin']);

            $admin->setDefaultRole($this->name, '127.0.0.1', null);
            self::assertFalse($admin->privileges($this->name, '127.0.0.1')->roles[0]['default']);

            $admin->updateAccount($this->name, '127.0.0.1', [
                'ssl_mode' => 'specified',
                'ssl_cipher' => 'AES256-SHA',
                'ssl_issuer' => '/CN=ca',
                'ssl_subject' => '/CN=client',
            ]);
            $info = $admin->accountInfo($this->name, '127.0.0.1');
            self::assertSame('SPECIFIED', $info['SSL']);
            self::assertSame('AES256-SHA', $info['SSL cipher']);

            $admin->updateAccount($this->name, '127.0.0.1', ['ssl_mode' => 'none']);
            self::assertSame('none', $admin->accountInfo($this->name, '127.0.0.1')['SSL']);

            $admin->revokeRole($this->name, '127.0.0.1', $role);
        } finally {
            $this->pdo?->exec("DROP USER IF EXISTS '" . $this->name . "'@'127.0.0.1'");
            $this->pdo?->exec("DROP ROLE IF EXISTS '" . $role . "'@'%'");
        }
    }

    public function testCreateRoleThroughThePage(): void
    {
        $role = $this->name . '_group';

        try {
            $created = $this->app()->handle(Request::create('POST', '/users', [
                '_token' => 'tok',
                'name' => $role,
                'host' => '%',
                'as_role' => '1',
            ]));
            self::assertSame(302, $created->status());

            $admin = ServerConnection::open($this->credentials())->userAdmin();
            $entry = array_values(array_filter(
                $admin->users(),
                static fn (array $user): bool => $user['name'] === $role && $user['host'] === '%',
            ))[0] ?? null;
            self::assertNotNull($entry);
            self::assertTrue($entry['role']);
        } finally {
            $this->pdo?->exec("DROP ROLE IF EXISTS '" . $role . "'@'%'");
        }
    }

    public function testUserPagesEditPrivilegesAndDrop(): void
    {
        $created = $this->app()->handle(Request::create('POST', '/users', [
            '_token' => 'tok',
            'name' => $this->name,
            'host' => '127.0.0.1',
            'password' => 'Passw0rd!123',
        ]));
        self::assertSame(302, $created->status());

        $show = $this->app()->handle(Request::create('GET', '/users/' . $this->name . '?host=127.0.0.1'));
        self::assertSame(200, $show->status());
        self::assertStringContainsString('Global privileges', $show->body());
        self::assertStringContainsString('Database privileges', $show->body());
        self::assertStringContainsString('Table privileges', $show->body());
        self::assertStringContainsString('Role membership', $show->body());

        $saved = $this->app()->handle(Request::create('POST', '/users/' . $this->name . '/privileges', [
            '_token' => 'tok',
            'host' => '127.0.0.1',
            'scope' => 'global',
            'global' => ['SELECT'],
        ]));
        self::assertSame(302, $saved->status());

        $admin = ServerConnection::open($this->credentials())->userAdmin();
        self::assertTrue($admin->privileges($this->name, '127.0.0.1')->global['SELECT']);

        $dropped = $this->app()->handle(Request::create('POST', '/users/' . $this->name . '/drop?host=127.0.0.1', [
            '_token' => 'tok',
            'host' => '127.0.0.1',
        ]));
        self::assertSame(302, $dropped->status());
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
