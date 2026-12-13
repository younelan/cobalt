<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\Privileges;
use PHPUnit\Framework\TestCase;

final class PrivilegesTest extends TestCase
{
    public function testGlobalAllPrivilegesAllowsEverything(): void
    {
        $privileges = Privileges::fromMySqlGrants([
            "GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER ON *.* TO 'root'@'localhost'",
        ]);

        self::assertTrue($privileges->allows('UPDATE', 'shop', 'orders'));
        self::assertTrue($privileges->allows('DROP', 'other', 'x'));
    }

    public function testDatabaseScopedGrant(): void
    {
        $privileges = Privileges::fromMySqlGrants([
            'GRANT SELECT, INSERT ON `shop`.* TO `app`@`%`',
            'GRANT USAGE ON *.* TO `app`@`%`',
        ]);

        self::assertTrue($privileges->allows('SELECT', 'shop', 'orders'));
        self::assertTrue($privileges->allows('INSERT', 'shop', 'orders'));
        self::assertFalse($privileges->allows('UPDATE', 'shop', 'orders'));
        self::assertFalse($privileges->allows('SELECT', 'other', 'orders'));
    }

    public function testTableScopedGrantDoesNotLeak(): void
    {
        $privileges = Privileges::fromMySqlGrants([
            'GRANT SELECT ON `shop`.`orders` TO `reader`@`%`',
        ]);

        self::assertTrue($privileges->allows('SELECT', 'shop', 'orders'));
        self::assertFalse($privileges->allows('SELECT', 'shop', 'customers'));
        self::assertFalse($privileges->allows('DELETE', 'shop', 'orders'));
    }

    public function testRulesFactoryHonoursTableScope(): void
    {
        $privileges = \Cobalt\Db\Privileges::fromRules([
            ['privileges' => ['SELECT'], 'database' => 'app', 'table' => 'orders'],
        ]);

        self::assertTrue($privileges->allows('SELECT', 'app', 'orders'));
        self::assertFalse($privileges->allows('SELECT', 'app', 'customers'));
        self::assertFalse($privileges->allows('INSERT', 'app', 'orders'));
    }

    public function testUnparseableLinesAreIgnored(): void
    {
        $privileges = Privileges::fromMySqlGrants(['not a grant']);

        self::assertFalse($privileges->allows('SELECT', 'shop', 'orders'));
    }
}
