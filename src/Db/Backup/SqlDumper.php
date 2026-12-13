<?php

declare(strict_types=1);

namespace Cobalt\Db\Backup;

use Cobalt\Db\Driver\Ddl;
use Cobalt\Db\Schema\Schema;
use Cobalt\Db\Schema\Table;
use PDO;
use Generator;

/**
 * Portable SQL dump used for on-demand backups. Structure comes from the introspected model and
 * DDL emitter; rows are streamed so large tables do not have to fit in memory.
 */
final class SqlDumper
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Ddl $ddl,
        private readonly Schema $schema,
        private readonly string $driver,
    ) {
    }

    /**
     * @param list<Table> $tables
     * @return Generator<int, string>
     */
    public function dump(array $tables, bool $structure, bool $data): Generator
    {
        yield "-- Cobalt SQL backup\n";
        yield '-- Generated ' . date('Y-m-d H:i:s') . "\n";
        yield '-- Database: ' . $this->schema->name . "\n\n";

        if ($data || $structure) {
            yield $this->driver === 'pgsql'
                ? "SET CONSTRAINTS ALL DEFERRED;\n\n"
                : "SET FOREIGN_KEY_CHECKS=0;\n\n";
        }

        foreach ($tables as $table) {
            yield '-- Table ' . $table->name . "\n";

            if ($structure) {
                $tableRef = $this->ddl->quote($table->schema) . '.' . $this->ddl->quote($table->name);
                yield 'DROP TABLE IF EXISTS ' . $tableRef . ($this->driver === 'pgsql' ? ' CASCADE' : '') . ";\n";
                $statement = $this->ddl->createTable($table);
                yield $statement->sql . ";\n";

                foreach ($statement->warnings as $warning) {
                    yield '-- Warning: ' . $warning . "\n";
                }

                yield "\n";
            }

            if ($data) {
                yield from $this->rows($table);
            }

            yield "\n";
        }

        if ($data) {
            foreach ($this->identitySequences($tables) as $statement) {
                yield $statement . "\n";
            }
        }

        if ($this->driver !== 'pgsql') {
            yield "\nSET FOREIGN_KEY_CHECKS=1;\n";
        }
    }

    /**
     * @return Generator<int, string>
     */
    private function rows(Table $table): Generator
    {
        $columns = array_values(array_filter($table->columns, static fn ($column): bool => !$column->generated));

        if ($columns === []) {
            return;
        }

        $quote = $this->ddl->quote(...);
        $tableRef = $quote($table->schema) . '.' . $quote($table->name);
        $columnSql = implode(', ', array_map(static fn ($column): string => $quote($column->name), $columns));
        $statement = $this->pdo->query('SELECT ' . $columnSql . ' FROM ' . $tableRef);

        while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
            $values = [];

            foreach ($columns as $column) {
                $values[] = $this->literal($row[$column->name] ?? null);
            }

            yield 'INSERT INTO ' . $tableRef . ' (' . $columnSql . ') VALUES (' . implode(', ', $values) . ");\n";
        }
    }

    /**
     * PostgreSQL identity sequences do not advance when explicit IDs are restored.
     *
     * @param list<Table> $tables
     * @return Generator<int, string>
     */
    private function identitySequences(array $tables): Generator
    {
        if ($this->driver !== 'pgsql') {
            return;
        }

        foreach ($tables as $table) {
            foreach ($table->columns as $column) {
                if (!$column->autoIncrement) {
                    continue;
                }

                $tableRef = $this->ddl->quote($table->schema) . '.' . $this->ddl->quote($table->name);
                $columnRef = $this->ddl->quote($column->name);
                $lookup = $this->pdo->quote($table->schema . '.' . $table->name);
                $columnLookup = $this->pdo->quote($column->name);

                yield 'SELECT setval(pg_get_serial_sequence(' . $lookup . ', ' . $columnLookup . '), COALESCE(MAX(' . $columnRef . '), 1)) FROM ' . $tableRef . ';';
            }
        }
    }

    private function literal(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return $this->pdo->quote((string) $value);
    }
}
