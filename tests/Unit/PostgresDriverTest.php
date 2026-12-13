<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\Credentials;
use Cobalt\Db\Driver\PostgresDriver;
use PHPUnit\Framework\TestCase;

final class PostgresDriverTest extends TestCase
{
    public function testDsnDefaultsDatabaseAndDisablesGss(): void
    {
        $dsn = (new PostgresDriver())->dsn(new Credentials('db.internal', 5433, 'app', 'secret', 'pgsql', null));

        self::assertSame('pgsql:host=db.internal;port=5433;dbname=postgres;gssencmode=disable', $dsn);
    }

    public function testDsnUsesTheGivenDatabase(): void
    {
        $dsn = (new PostgresDriver())->dsn(new Credentials('127.0.0.1', 5432, 'youness', '', 'pgsql', 'shop'));

        self::assertStringContainsString('dbname=shop', $dsn);
        self::assertStringContainsString('gssencmode=disable', $dsn);
    }
}
