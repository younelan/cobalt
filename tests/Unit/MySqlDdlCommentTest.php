<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\Ddl\MySqlDdl;
use Cobalt\Db\Schema\Column;
use PHPUnit\Framework\TestCase;

final class MySqlDdlCommentTest extends TestCase
{
    public function testColumnCommentIsPartOfTheDDL(): void
    {
        $column = new Column('note', 3, 'varchar(190)', 'text', true, null, false, false, 'Shown in the grid');

        $sql = (new MySqlDdl())->addColumn('tasks', $column, 'app')->sql;

        self::assertStringContainsString('COMMENT \'Shown in the grid\'', $sql);
    }
}
