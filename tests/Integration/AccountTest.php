<?php

declare(strict_types=1);

namespace Cobalt\Tests\Integration;

use Cobalt\App;
use Cobalt\Http\Auth;
use Cobalt\Http\Request;
use Cobalt\Store\AccountStore;
use Cobalt\Store\Crypto;
use PDO;
use PHPUnit\Framework\TestCase;

final class AccountTest extends TestCase
{
    private string $directory = '';
    private string $storePath = '';
    private string $keyPath = '';

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/cobalt-account-' . bin2hex(random_bytes(4));
        mkdir($this->directory, 0o700, true);
        $this->storePath = $this->directory . '/cobalt.sqlite';
        $this->keyPath = $this->directory . '/app_key.php';
        Crypto::generateKeyFile($this->keyPath);

        $store = new AccountStore($this->storePath);
        $store->createUser('admin', 'correct horse battery');
        $store->addConnection(1, [
            'name' => 'Local MySQL',
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => 3306,
            'username' => 'root',
            'password' => Crypto::fromFile($this->keyPath)->encrypt(''),
            'database' => null,
        ]);

        $_SESSION = [];
        $_COOKIE = [];
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->directory);
    }

    public function testPasswordsAndConnectionSecretsAreNotStoredInPlainText(): void
    {
        $pdo = new PDO('sqlite:' . $this->storePath);
        $user = $pdo->query('SELECT password_hash FROM users WHERE username = "admin"')->fetchColumn();
        $connection = $pdo->query('SELECT password FROM connections')->fetchColumn();

        self::assertIsString($user);
        self::assertStringStartsWith('$', (string) $user);
        self::assertNotSame('', $connection);
        self::assertStringNotContainsString('ThisIsThePassword', (string) $connection);
    }

    public function testAuthDecryptsTheSelectedConnection(): void
    {
        $store = new AccountStore($this->storePath);
        $crypto = Crypto::fromFile($this->keyPath);
        $store->addConnection(1, [
            'name' => 'With password',
            'driver' => 'mysql',
            'host' => 'db.internal',
            'port' => 3307,
            'username' => 'app',
            'password' => $crypto->encrypt('ThisIsThePassword'),
            'database' => null,
        ]);

        $auth = new Auth('account', $store, $this->keyPath);
        self::assertTrue($auth->loginAccount('admin', 'correct horse battery'));
        self::assertFalse($auth->loginAccount('admin', 'wrong'));

        self::assertTrue($auth->selectConnection(2));
        $credentials = $auth->credentials();

        self::assertNotNull($credentials);
        self::assertSame('db.internal', $credentials->host);
        self::assertSame(3307, $credentials->port);
        self::assertSame('ThisIsThePassword', $credentials->password);
    }

    public function testAccountLoginAndConnectionPickerOverHttp(): void
    {
        $app = $this->app();
        $_SESSION['_csrf'] = 'tok';

        $login = $app->handle(Request::create('GET', '/login'));
        self::assertSame(200, $login->status());
        self::assertStringContainsString('name="username"', $login->body());

        $posted = $app->handle(Request::create('POST', '/login', [
            '_token' => 'tok',
            'username' => 'admin',
            'password' => 'correct horse battery',
        ]));
        self::assertSame(302, $posted->status());
        self::assertSame('/index.php/connections', $posted->headers()['Location']);

        $connections = $app->handle(Request::create('GET', '/connections'));
        self::assertSame(200, $connections->status());
        self::assertStringContainsString('Local MySQL', $connections->body());
        self::assertStringContainsString('Add connection', $connections->body());

        $selected = $app->handle(Request::create('POST', '/connections/1/select', ['_token' => 'tok']));
        self::assertSame(302, $selected->status());

        $home = $app->handle(Request::create('GET', '/'));
        self::assertSame(200, $home->status());
        self::assertStringContainsString('Welcome', $home->body());
    }

    public function testAccountModeRequiresAConnectionBeforeOtherPages(): void
    {
        $app = $this->app();
        $_SESSION['_csrf'] = 'tok';

        $app->handle(Request::create('POST', '/login', [
            '_token' => 'tok',
            'username' => 'admin',
            'password' => 'correct horse battery',
        ]));

        $response = $app->handle(Request::create('GET', '/databases'));

        self::assertSame(302, $response->status());
        self::assertSame('/index.php/connections', $response->headers()['Location']);
    }

    private function app(): App
    {
        /** @var array<string, mixed> $config */
        $config = require dirname(__DIR__, 2) . '/config/config.php';
        $config['debug'] = true;
        $config['auth_mode'] = 'account';
        $config['account_store'] = $this->storePath;
        $config['app_key_file'] = $this->keyPath;

        /** @var callable(Request, array<string, mixed>): App $factory */
        $factory = require dirname(__DIR__, 2) . '/src/bootstrap.php';

        return $factory(Request::create('GET', '/'), $config);
    }
}
