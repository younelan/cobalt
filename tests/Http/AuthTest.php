<?php

declare(strict_types=1);

namespace Cobalt\Tests\Http;

use Cobalt\Db\Credentials;
use Cobalt\Http\Auth;
use PHPUnit\Framework\TestCase;

final class AuthTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function testNoCredentialsMeansNotAuthenticated(): void
    {
        $auth = new Auth();

        self::assertFalse($auth->check());
        self::assertNull($auth->credentials());
    }

    public function testLoginStoresCredentials(): void
    {
        $auth = new Auth();
        $auth->login(new Credentials('localhost', 3306, 'root', 'secret'));

        self::assertTrue($auth->check());
        self::assertSame('root', $auth->credentials()?->username);
        self::assertSame('secret', $auth->credentials()?->password);
    }

    public function testLogoutClearsCredentials(): void
    {
        $auth = new Auth();
        $auth->login(new Credentials('localhost', 3306, 'root', 'secret'));
        $auth->logout();

        self::assertFalse($auth->check());
        self::assertArrayNotHasKey('cobalt_credentials', $_SESSION);
    }

    public function testCorruptSessionDataIsIgnored(): void
    {
        $_SESSION['cobalt_credentials'] = 'not-an-array';

        self::assertFalse((new Auth())->check());
    }
}
