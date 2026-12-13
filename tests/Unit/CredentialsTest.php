<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\Credentials;
use PHPUnit\Framework\TestCase;

final class CredentialsTest extends TestCase
{
    public function testPostgresDefaultsTo5432WithoutPort(): void
    {
        $credentials = Credentials::fromInput(['host' => 'localhost', 'username' => 'youness', 'driver' => 'pgsql']);

        self::assertNotNull($credentials);
        self::assertSame(5432, $credentials->port);
        self::assertSame('localhost', $credentials->host);
    }

    public function testMysqlDefaultsTo3306(): void
    {
        $credentials = Credentials::fromInput(['host' => 'localhost', 'username' => 'root', 'driver' => 'mysql']);

        self::assertNotNull($credentials);
        self::assertSame(3306, $credentials->port);
    }

    public function testExplicitPortWins(): void
    {
        $credentials = Credentials::fromInput(['host' => 'db.internal:15432', 'username' => 'u', 'driver' => 'pgsql']);

        self::assertNotNull($credentials);
        self::assertSame('db.internal', $credentials->host);
        self::assertSame(15432, $credentials->port);
    }

    public function testBlankDatabaseBecomesNull(): void
    {
        $credentials = Credentials::fromInput(['host' => 'h', 'username' => 'u', 'driver' => 'pgsql', 'database' => '  ']);

        self::assertNotNull($credentials);
        self::assertNull($credentials->database);
    }
}
