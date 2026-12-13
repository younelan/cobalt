<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\Compare\ColumnDiff;
use Cobalt\Db\Compare\SchemaComparator;
use Cobalt\Db\Compare\TableDiff;
use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\Index;
use Cobalt\Db\Schema\IndexPart;
use Cobalt\Db\Schema\Schema;
use Cobalt\Db\Schema\Table;
use PHPUnit\Framework\TestCase;

final class SchemaComparatorTest extends TestCase
{
    public function testIdenticalTablesAreReportedAsSuch(): void
    {
        $diff = (new SchemaComparator())->compare($this->schema([$this->table('id', 'int')]), $this->schema([$this->table('id', 'int')]));

        self::assertSame(TableDiff::IDENTICAL, $diff->tables[0]->status);
        self::assertSame(0, $diff->counts()['different']);
    }

    public function testTypeChangeIsReportedWithTheField(): void
    {
        $diff = (new SchemaComparator())->compare(
            $this->schema([$this->table('id', 'bigint')]),
            $this->schema([$this->table('id', 'int')]),
        );

        $table = $diff->tables[0];
        self::assertSame(TableDiff::DIFFERENT, $table->status);
        self::assertSame(ColumnDiff::CHANGED, $table->columns[0]->status);
        self::assertSame(['type'], $table->columns[0]->differences);
    }

    public function testNullabilityAndDefaultAreCompared(): void
    {
        $left = $this->schema([$this->table('id', 'int', nullable: true, default: '0')]);
        $right = $this->schema([$this->table('id', 'int', nullable: false, default: null)]);
        $column = (new SchemaComparator())->compare($left, $right)->tables[0]->columns[0];

        self::assertSame(['nullable', 'default'], $column->differences);
    }

    public function testTablesOnlyOnOneSideAreMissing(): void
    {
        $left = $this->schema([$this->table('id', 'int')]);
        $right = $this->schema([]);

        self::assertSame(TableDiff::MISSING_RIGHT, (new SchemaComparator())->compare($left, $right)->tables[0]->status);
        self::assertSame(TableDiff::MISSING_LEFT, (new SchemaComparator())->compare($right, $left)->tables[0]->status);
    }

    public function testMissingColumnsAreListedOnBothSides(): void
    {
        $left = $this->schema([$this->table('id', 'int', extra: [$this->column('name')])]);
        $right = $this->schema([$this->table('id', 'int')]);
        $columns = (new SchemaComparator())->compare($left, $right)->tables[0]->columns;

        self::assertCount(2, $columns);
        self::assertSame(ColumnDiff::MISSING_RIGHT, $columns[1]->status);
    }

    public function testCompareNamedMatchesDifferentlyNamedTables(): void
    {
        $left = $this->table('id', 'int');
        $right = $this->table('id', 'int');

        $diff = (new SchemaComparator())->compareNamed($left, $right, 'users');

        self::assertSame('users', $diff->name);
        self::assertSame(TableDiff::IDENTICAL, $diff->status);
    }

    public function testCompareNamedWithoutATargetReportsMissing(): void
    {
        $diff = (new SchemaComparator())->compareNamed($this->table('id', 'int'), null, 'users');

        self::assertSame(TableDiff::MISSING_RIGHT, $diff->status);
        self::assertNull($diff->right);
    }

    /**
     * @param list<Table> $tables
     */
    private function schema(array $tables): Schema
    {
        return new Schema('db', 'db', $tables);
    }

    /**
     * @param list<Column> $extra
     */
    private function table(
        string $name,
        string $type,
        bool $nullable = false,
        ?string $default = null,
        array $extra = [],
    ): Table {
        return new Table(
            name: 't',
            schema: 'db',
            engine: 'InnoDB',
            rows: 0,
            bytes: 0,
            comment: '',
            columns: [
                new Column($name, 1, $type, 'number', $nullable, $default, false, false),
                ...$extra,
            ],
            indexes: [new Index('PRIMARY', true, 'BTREE', [new IndexPart($name)])],
            foreignKeys: [],
        );
    }

    private function column(string $name): Column
    {
        return new Column($name, 2, 'varchar(10)', 'text', true, null, false, false);
    }
}
