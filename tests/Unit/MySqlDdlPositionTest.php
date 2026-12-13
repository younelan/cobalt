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

    public function testSeveralColumnsCanBeAddedInOneAlter(): void
    {
        $columns = [
            new Column('b', 2, 'int', 'number', true, null, false, false),
            new Column('c', 3, 'varchar(20)', 'text', true, null, false, false),
        ];

        $sql = (new MySqlDdl())->addColumns('tasks', $columns, 'app')->sql;

        self::assertStringContainsString('ADD COLUMN `b` int', $sql);
        self::assertStringContainsString('ADD COLUMN `c` varchar(20)', $sql);
        self::assertSame(1, substr_count($sql, 'ALTER TABLE'));
    }

    public function testTableOptionsAndColumnMove(): void
    {
        $ddl = new MySqlDdl();
        $options = $ddl->tableOptions('tasks', [
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => "it's a table",
        ], 'app')->sql;

        self::assertStringContainsString('ENGINE=InnoDB', $options);
        self::assertStringContainsString('COLLATE=utf8mb4_0900_ai_ci', $options);
        self::assertStringContainsString("COMMENT='it''s a table'", $options);

        $column = new Column('note', 2, 'int', 'number', true, null, false, false);
        self::assertStringEndsWith(' AFTER `id`', $ddl->modifyColumn('tasks', $column, 'app', 'id')->sql);
    }

    public function testMultipleColumnsDropInOneAlter(): void
    {
        $sql = (new MySqlDdl())->dropColumns('tasks', ['a', 'b'], 'app')->sql;

        self::assertStringContainsString('DROP COLUMN `a`, DROP COLUMN `b`', $sql);
    }
}
