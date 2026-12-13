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

final class PostgresUsersTest extends TestCase
{
    private Credentials $credentials;
    private string $name = '';
    private string $table = '';
    private ?PDO $pdo = null;

    protected function setUp(): void
    {
        $_SESSION = ['_csrf' => 'tok'];
        $_COOKIE = [];
        $this->name = 'cobalt_role_' . bin2hex(random_bytes(4));
        $this->table = 'cobalt_acl_' . bin2hex(random_bytes(4));
        $this->credentials = new Credentials(
            (string) (getenv('COBALT_TEST_PG_HOST') ?: '127.0.0.1'),
            (int) (getenv('COBALT_TEST_PG_PORT') ?: 5432),
            (string) (getenv('COBALT_TEST_PG_USER') ?: 'youness'),
            (string) (getenv('COBALT_TEST_PG_PASSWORD') ?: ''),
            'pgsql',
            (string) (getenv('COBALT_TEST_PG_DATABASE') ?: 'postgres'),
        );

        try {
            $this->pdo = ServerConnection::open($this->credentials)->pdo();
        } catch (ConnectionFailed $failed) {
            self::markTestSkipped('No PostgreSQL for integration tests: ' . $failed->getMessage());
        }

        $_SESSION['cobalt_credentials'] = $this->credentials->toSession();
    }

    protected function tearDown(): void
    {
        if ($this->pdo === null) {
            return;
        }

        try {
            $this->pdo->exec('DROP TABLE IF EXISTS public."' . $this->table . '"');
        } catch (\Throwable) {
            // Best effort.
        }

        try {
            $admin = ServerConnection::open($this->credentials)->userAdmin();
            $admin->revokeDatabase($this->name, null, 'postgres', ['CONNECT']);
            $admin->drop($this->name, null);
        } catch (\Throwable) {
            // Already gone.
        }
    }

    public function testPrivilegeMatricesCoverDatabaseSchemaTableAndColumn(): void
    {
        $admin = ServerConnection::open($this->credentials)->userAdmin();
        $admin->create($this->name, null, 'Passw0rd!123');

        $privileges = $admin->privileges($this->name, null, 'postgres');
        self::assertTrue($privileges->global['LOGIN']);
        self::assertFalse($privileges->global['SUPERUSER']);

        $admin->grant($this->name, null, PrivilegeTarget::global(), 'CREATEDB');
        $admin->grant($this->name, null, PrivilegeTarget::database('postgres'), 'CONNECT');
        $admin->grant($this->name, null, PrivilegeTarget::schema('public'), 'USAGE');
        $this->pdo->exec('CREATE TABLE public."' . $this->table . '" (id integer PRIMARY KEY, label text)');
        $admin->grant($this->name, null, PrivilegeTarget::table('postgres', 'public', $this->table), 'SELECT');
        $admin->grant($this->name, null, PrivilegeTarget::column('postgres', 'public', $this->table, 'label'), 'UPDATE');

        $privileges = $admin->privileges($this->name, null, 'postgres');
        self::assertTrue($privileges->global['CREATEDB']);
        self::assertTrue($privileges->databasePrivileges('postgres')['CONNECT']);
        self::assertTrue($privileges->schemaPrivileges('public')['USAGE']);
        self::assertTrue($privileges->tablePrivileges('postgres', 'public', $this->table)['SELECT']);

        $column = array_values(array_filter(
            $privileges->columns,
            fn (array $entry): bool => $entry['column'] === 'label',
        ))[0] ?? null;
        self::assertNotNull($column);
        self::assertTrue($column['privileges']['UPDATE']);

        $admin->revoke($this->name, null, PrivilegeTarget::column('postgres', 'public', $this->table, 'label'), 'UPDATE');
        $admin->revoke($this->name, null, PrivilegeTarget::table('postgres', 'public', $this->table), 'SELECT');
        $admin->revoke($this->name, null, PrivilegeTarget::schema('public'), 'USAGE');
        $admin->revoke($this->name, null, PrivilegeTarget::database('postgres'), 'CONNECT');
        $admin->revoke($this->name, null, PrivilegeTarget::global(), 'CREATEDB');

        self::assertFalse($admin->privileges($this->name, null)->global['CREATEDB']);
    }

    public function testAccountSettingsAndPassword(): void
    {
        $admin = ServerConnection::open($this->credentials)->userAdmin();
        $admin->create($this->name, null, 'Passw0rd!123');

        $admin->updateAccount($this->name, null, [
            'login' => true,
            'createdb' => true,
            'connlimit' => 7,
            'valid_until' => '2030-01-01 00:00:00+00',
        ]);

        $info = $admin->accountInfo($this->name, null);
        self::assertSame('yes', $info['Create databases']);
        self::assertSame('7', $info['Connection limit']);
        self::assertStringContainsString('2030', $info['Password valid until']);

        $admin->changePassword($this->name, null, 'N3wPassw0rd!');
        $admin->updateAccount($this->name, null, ['createdb' => false]);
        self::assertSame('no', $admin->accountInfo($this->name, null)['Create databases']);
    }

    public function testRenameAndOwnedObjects(): void
    {
        $admin = ServerConnection::open($this->credentials)->userAdmin();
        $admin->create($this->name, null, 'Passw0rd!123');
        $renamed = $this->name . '_r';

        try {
            $admin->rename($this->name, null, $renamed, null);
            self::assertContains($renamed, array_column($admin->users(), 'name'));
            self::assertSame([], $admin->ownedObjects($renamed, null)['Tables']);
        } finally {
            $admin->drop($renamed, null);
        }
    }

    public function testRoleSettingsDefaultsAndAdminOption(): void
    {
        $admin = ServerConnection::open($this->credentials)->userAdmin();
        $memberRole = $this->name . '_member';
        $admin->create($this->name, null, 'Passw0rd!123');

        try {
            $admin->setSetting($this->name, null, 'search_path', 'public, pg_catalog');
            $settings = $admin->settings($this->name, null);
            self::assertSame('search_path', $settings[0]['parameter']);
            $admin->resetSetting($this->name, null, 'search_path');
            self::assertSame([], $admin->settings($this->name, null));

            $admin->grantDefault($this->name, null, null, 'TABLES', 'PUBLIC', 'SELECT');
            $defaults = $admin->defaultPrivileges($this->name, null);
            self::assertSame('PUBLIC', $defaults[0]['grantee']);
            self::assertContains('SELECT', $defaults[0]['privileges']);
            $admin->revokeDefault($this->name, null, null, 'TABLES', 'PUBLIC', 'SELECT');
            self::assertSame([], $admin->defaultPrivileges($this->name, null));

            $admin->createRole($memberRole, null);
            $admin->grantRole($this->name, null, $memberRole, true);
            $entry = $admin->privileges($this->name, null, 'postgres')->roles[0];
            self::assertTrue($entry['admin']);

            $admin->revokeRoleAdmin($this->name, null, $memberRole);
            self::assertFalse($admin->privileges($this->name, null, 'postgres')->roles[0]['admin']);
            $admin->revokeRole($this->name, null, $memberRole);
        } finally {
            $admin->drop($memberRole, null);
            $this->pdo?->exec('DROP ROLE IF EXISTS "' . $this->name . '_member"');
        }
    }

    public function testSettingsAndDefaultPrivilegePages(): void
    {
        $admin = ServerConnection::open($this->credentials)->userAdmin();
        $admin->create($this->name, null, 'Passw0rd!123');

        $setting = $this->app()->handle(Request::create('POST', '/users/' . $this->name . '/settings', [
            '_token' => 'tok',
            'context' => 'postgres',
            'action' => 'set',
            'parameter' => 'search_path',
            'value' => 'public, pg_catalog',
        ]));
        self::assertSame(302, $setting->status());
        self::assertSame('search_path', $admin->settings($this->name, null)[0]['parameter']);

        $granted = $this->app()->handle(Request::create('POST', '/users/' . $this->name . '/defaults', [
            '_token' => 'tok',
            'context' => 'postgres',
            'action' => 'grant',
            'schema' => '',
            'object' => 'TABLES',
            'grantee' => 'PUBLIC',
            'privileges' => ['SELECT'],
        ]));
        self::assertSame(302, $granted->status());
        $defaults = $admin->defaultPrivileges($this->name, null);
        self::assertSame('PUBLIC', $defaults[0]['grantee']);

        $revoked = $this->app()->handle(Request::create('POST', '/users/' . $this->name . '/defaults', [
            '_token' => 'tok',
            'context' => 'postgres',
            'action' => 'revoke',
            'schema' => '',
            'object' => 'TABLES',
            'grantee' => 'PUBLIC',
            'privileges' => ['SELECT'],
        ]));
        self::assertSame(302, $revoked->status());
        self::assertSame([], $admin->defaultPrivileges($this->name, null));

        $admin->resetSetting($this->name, null, 'search_path');
        $admin->drop($this->name, null);
    }

    public function testUserPagesShowAndSavePrivileges(): void
    {
        $created = $this->app()->handle(Request::create('POST', '/users', [
            '_token' => 'tok',
            'name' => $this->name,
            'password' => 'Passw0rd!123',
            'global' => ['LOGIN', 'CREATEDB'],
        ]));
        self::assertSame(302, $created->status());

        $show = $this->app()->handle(Request::create('GET', '/users/' . $this->name . '?db=postgres'));
        self::assertSame(200, $show->status());
        self::assertStringContainsString('Global privileges', $show->body());
        self::assertStringContainsString('Database privileges', $show->body());
        self::assertStringContainsString('Schema privileges', $show->body());
        self::assertStringContainsString('Table privileges', $show->body());
        self::assertStringContainsString('Role settings', $show->body());
        self::assertStringContainsString('Default privileges', $show->body());

        $saved = $this->app()->handle(Request::create('POST', '/users/' . $this->name . '/privileges', [
            '_token' => 'tok',
            'scope' => 'global',
            'context' => 'postgres',
            'global' => ['LOGIN', 'CREATEDB'],
        ]));
        self::assertSame(302, $saved->status());

        $admin = ServerConnection::open($this->credentials)->userAdmin();
        self::assertTrue($admin->privileges($this->name, null, 'postgres')->global['CREATEDB']);

        $dropped = $this->app()->handle(Request::create('POST', '/users/' . $this->name . '/drop', [
            '_token' => 'tok',
            'host' => '',
        ]));
        self::assertSame(302, $dropped->status());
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
