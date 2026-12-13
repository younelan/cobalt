<?php

declare(strict_types=1);

namespace Cobalt\Tests\Db;

use Cobalt\Db\Credentials;
use PHPUnit\Framework\TestCase;

final class CredentialsTest extends TestCase
{
    public function testDefaultPort(): void
    {
        $credentials = Credentials::fromInput(['host' => 'localhost', 'username' => 'root', 'password' => '']);

        self::assertNotNull($credentials);
        self::assertSame('localhost', $credentials->host);
        self::assertSame(3306, $credentials->port);
        self::assertSame('localhost', $credentials->serverLabel());
    }

    public function testExplicitPortInHost(): void
    {
        $credentials = Credentials::fromInput(['host' => 'db.internal:3307', 'username' => 'root']);

        self::assertNotNull($credentials);
        self::assertSame('db.internal', $credentials->host);
        self::assertSame(3307, $credentials->port);
        self::assertSame('db.internal:3307', $credentials->serverLabel());
    }

    public function testHostIsTrimmed(): void
    {
        $credentials = Credentials::fromInput(['host' => '  localhost  ', 'username' => ' root ']);

        self::assertNotNull($credentials);
        self::assertSame('localhost', $credentials->host);
        self::assertSame('root', $credentials->username);
    }

    public function testMissingFieldsReturnNull(): void
    {
        self::assertNull(Credentials::fromInput(['host' => '', 'username' => 'root']));
        self::assertNull(Credentials::fromInput(['host' => 'localhost', 'username' => '']));
        self::assertNull(Credentials::fromInput([]));
    }

    public function testDsnCarriesCharset(): void
    {
        $credentials = new Credentials('localhost', 3306, 'root', '');

        self::assertSame('mysql:host=localhost;port=3306;charset=utf8mb4', $credentials->dsn());
    }

    public function testSessionRoundTripKeepsPassword(): void
    {
        $original = new Credentials('db.internal', 3307, 'app', 'secret');
        $restored = Credentials::fromSession($original->toSession());

        self::assertNotNull($restored);
        self::assertSame('db.internal', $restored->host);
        self::assertSame(3307, $restored->port);
        self::assertSame('app', $restored->username);
        self::assertSame('secret', $restored->password);
    }

    public function testIncompleteSessionDataIsRejected(): void
    {
        self::assertNull(Credentials::fromSession(['host' => 'localhost']));
        self::assertNull(Credentials::fromSession(['username' => 'root']));
    }
}
