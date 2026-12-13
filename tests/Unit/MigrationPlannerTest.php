<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\Compare\SchemaComparator;
use Cobalt\Db\Ddl\MigrationPlanner;
use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\ForeignKey;
use Cobalt\Db\Schema\Index;
use Cobalt\Db\Schema\IndexPart;
use Cobalt\Db\Schema\Schema;
use Cobalt\Db\Schema\Table;
use PHPUnit\Framework\TestCase;

final class MigrationPlannerTest extends TestCase
{
    public function testIdenticalSchemasProduceNoStatements(): void
    {
        $schema = $this->schema('shop', [$this->users()]);
        $diff = (new SchemaComparator())->compare($schema, $schema);

        self::assertSame([], (new MigrationPlanner())->statements($diff));
        self::assertSame(1, $diff->counts()['identical']);
    }

    public function testMissingTableBecomesCreateTable(): void
    {
        $left = $this->schema('source', [$this->users()]);
        $right = $this->schema('target', []);
        $statements = (new MigrationPlanner())->statements((new SchemaComparator())->compare($left, $right));

        self::assertCount(1, $statements);
        self::assertStringContainsString('CREATE TABLE `x`.`users`', $statements[0]->sql);
        self::assertStringContainsString('PRIMARY KEY (`id`)', $statements[0]->sql);
        self::assertFalse($statements[0]->destructive);
    }

    public function testExtraTableOnTargetIsDroppedAndFlagged(): void
    {
        $left = $this->schema('source', []);
        $right = $this->schema('target', [$this->users()]);
        $statements = (new MigrationPlanner())->statements((new SchemaComparator())->compare($left, $right));

        self::assertCount(1, $statements);
        self::assertSame('DROP TABLE `x`.`users`', $statements[0]->sql);
        self::assertTrue($statements[0]->destructive);
    }

    public function testAddedColumnBecomesAddColumn(): void
    {
        $rightUsers = $this->users();
        $leftUsers = $this->users(['age' => $this->column('age', 'int', false, '0')]);
        $statements = $this->statementsFor($leftUsers, $rightUsers);

        self::assertSame(
            'ALTER TABLE `x`.`users` ADD COLUMN `age` int NOT NULL DEFAULT 0',
            $statements[0]->sql,
        );
    }

    public function testTypeChangeBecomesModifyColumn(): void
    {
        $leftUsers = $this->users(['email' => $this->column('email', 'varchar(320)', false)]);
        $rightUsers = $this->users();
        $statements = $this->statementsFor($leftUsers, $rightUsers);

        self::assertSame(
            'ALTER TABLE `x`.`users` MODIFY COLUMN `email` varchar(320) NOT NULL',
            $statements[0]->sql,
        );
    }

    public function testExtraColumnOnTargetIsDroppedAndFlagged(): void
    {
        $leftUsers = $this->users();
        $rightUsers = $this->users(['legacy' => $this->column('legacy', 'text', true)]);
        $statements = $this->statementsFor($leftUsers, $rightUsers);

        self::assertSame('ALTER TABLE `x`.`users` DROP COLUMN `legacy`', $statements[0]->sql);
        self::assertTrue($statements[0]->destructive);
    }

    public function testIndexStatements(): void
    {
        $leftUsers = $this->users(indexes: [
            $this->primary(),
            $this->index('uniq_email', ['email'], unique: true),
        ]);
        $rightUsers = $this->users();
        $statements = $this->statementsFor($leftUsers, $rightUsers);

        self::assertSame(
            'ALTER TABLE `x`.`users` ADD UNIQUE KEY `uniq_email` (`email`)',
            $statements[0]->sql,
        );
    }

    public function testForeignKeyStatements(): void
    {
        $leftOrders = $this->orders();
        $rightOrders = $this->orders(withForeignKey: false);
        $statements = $this->statementsFor($leftOrders, $rightOrders);

        self::assertSame(
            'ALTER TABLE `x`.`orders` ADD CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT',
            $statements[0]->sql,
        );
    }

    public function testCreateTableKeepsNullabilityDefaultAndAutoIncrement(): void
    {
        $diff = (new SchemaComparator())->compare(
            $this->schema('source', [$this->users()]),
            $this->schema('target', []),
        );
        $sql = (new MigrationPlanner())->statements($diff)[0]->sql;

        self::assertStringContainsString('`id` int unsigned NOT NULL AUTO_INCREMENT', $sql);
        self::assertStringContainsString(') ENGINE=InnoDB', $sql);
    }

    /**
     * @param list<Column> $extraColumns
     * @param list<Index> $indexes
     */
    private function statementsFor(Table $left, Table $right): array
    {
        $diff = (new SchemaComparator())->compare(
            $this->schema('source', [$left]),
            $this->schema('target', [$right]),
        );

        return (new MigrationPlanner())->statements($diff);
    }

    /**
     * @param array<string, Column> $overrides columns added to, or replacing, the defaults
     * @param list<Index> $indexes
     */
    private function users(array $overrides = [], ?array $indexes = null): Table
    {
        $columns = [
            'id' => $this->column('id', 'int unsigned', false, null, true),
            'email' => $this->column('email', 'varchar(190)', false),
        ];

        foreach ($overrides as $name => $column) {
            $columns[$name] = $column;
        }

        return new Table(
            name: 'users',
            schema: 'x',
            engine: 'InnoDB',
            rows: 0,
            bytes: 0,
            comment: '',
            columns: array_values($columns),
            indexes: $indexes ?? [$this->primary()],
            foreignKeys: [],
        );
    }

    private function orders(bool $withForeignKey = true): Table
    {
        return new Table(
            name: 'orders',
            schema: 'x',
            engine: 'InnoDB',
            rows: 0,
            bytes: 0,
            comment: '',
            columns: [
                $this->column('id', 'int unsigned', false, null, true),
                $this->column('user_id', 'int unsigned', false),
            ],
            indexes: [$this->primary()],
            foreignKeys: $withForeignKey ? [new ForeignKey(
                name: 'fk_orders_user',
                columns: ['user_id'],
                referencedSchema: 'x',
                referencedTable: 'users',
                referencedColumns: ['id'],
                onDelete: 'CASCADE',
                onUpdate: 'RESTRICT',
            )] : [],
        );
    }

    private function primary(): Index
    {
        return new Index('PRIMARY', true, 'BTREE', [new IndexPart('id')]);
    }

    /**
     * @param list<string> $columns
     */
    private function index(string $name, array $columns, bool $unique = false): Index
    {
        return new Index($name, $unique, 'BTREE', array_map(
            static fn (string $column): IndexPart => new IndexPart($column),
            $columns,
        ));
    }

    private function column(
        string $name,
        string $rawType,
        bool $nullable,
        ?string $default = null,
        bool $autoIncrement = false,
    ): Column {
        return new Column(
            name: $name,
            position: 0,
            rawType: $rawType,
            family: 'text',
            nullable: $nullable,
            default: $default,
            autoIncrement: $autoIncrement,
            generated: false,
        );
    }

    /**
     * @param list<Table> $tables
     */
    private function schema(string $name, array $tables): Schema
    {
        return new Schema($name, $name, $tables);
    }
}
