<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\Ddl\MySqlDdl;
use Cobalt\Db\Schema\Column;
use PHPUnit\Framework\TestCase;

final class MySqlDdlPositionTest extends TestCase
{
    public function testColumnCanBeAddedFirstOrAfterAnother(): void
    {
        $ddl = new MySqlDdl();
        $column = new Column('note', 2, 'varchar(50)', 'text', true, null, false, false);

        self::assertStringEndsWith(' FIRST', $ddl->addColumn('tasks', $column, 'app', null, true)->sql);
        self::assertStringEndsWith(' AFTER `id`', $ddl->addColumn('tasks', $column, 'app', 'id')->sql);
    }

    public function testMultipleColumnsDropInOneAlter(): void
    {
        $sql = (new MySqlDdl())->dropColumns('tasks', ['a', 'b'], 'app')->sql;

        self::assertStringContainsString('DROP COLUMN `a`, DROP COLUMN `b`', $sql);
    }
}
