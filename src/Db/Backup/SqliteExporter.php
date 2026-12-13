<?php

declare(strict_types=1);

namespace Cobalt\Db\Backup;

use Cobalt\Db\Driver\Driver;
use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\IndexPart;
use Cobalt\Db\Schema\Schema;
use Cobalt\Db\Schema\Table;
use PDO;
use RuntimeException;

/**
 * Builds a portable SQLite copy of selected tables. Types are reduced to SQLite affinities;
 * indexes and simple primary keys are preserved.
 */
final class SqliteExporter
{
    public function __construct(
        private readonly PDO $source,
        private readonly Schema $schema,
        private readonly Driver $driver,
    ) {
    }

    /**
     * @param list<Table> $tables
     */
    public function export(string $path, array $tables): void
    {
        $target = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $target->exec('PRAGMA foreign_keys = OFF');
        $target->beginTransaction();

        try {
            foreach ($tables as $table) {
                $this->createTable($target, $table);
            }

            foreach ($tables as $table) {
                $this->copyRows($target, $table);
            }

            $target->commit();
        } catch (\Throwable $error) {
            if ($target->inTransaction()) {
                $target->rollBack();
            }

            throw $error;
        }
    }

    private function createTable(PDO $target, Table $table): void
    {
        $quote = static fn (string $identifier): string => '"' . str_replace('"', '""', $identifier) . '"';
        $columns = array_values(array_filter($table->columns, static fn (Column $column): bool => !$column->generated));

        if ($columns === []) {
            throw new RuntimeException('Table ' . $table->name . ' has no exportable columns.');
        }

        $primary = $table->primaryIndex();
        $primaryColumns = $primary?->columnNames() ?? [];
        $auto = count($primaryColumns) === 1 && $this->isAutoIncrement($table, $primaryColumns[0]);
        $lines = [];

        foreach ($columns as $column) {
            $definition = '  ' . $quote($column->name) . ' ' . $this->type($column);

            if ($auto && $column->name === $primaryColumns[0]) {
                $definition .= ' PRIMARY KEY AUTOINCREMENT';
            } elseif (!$column->nullable) {
                $definition .= ' NOT NULL';
            }

            $lines[] = $definition;
        }

        if ($primary !== null && !$auto) {
            $lines[] = '  PRIMARY KEY (' . implode(', ', array_map($quote, $primaryColumns)) . ')';
        }

        foreach ($table->foreignKeys as $foreignKey) {
            $lines[] = '  FOREIGN KEY (' . implode(', ', array_map($quote, $foreignKey->columns)) . ') '
                . 'REFERENCES ' . $quote($foreignKey->referencedTable)
                . ' (' . implode(', ', array_map($quote, $foreignKey->referencedColumns)) . ')';
        }

        $target->exec('CREATE TABLE ' . $quote($table->name) . " (\n" . implode(",\n", $lines) . "\n)");

        foreach ($table->indexes as $index) {
            if ($index->isPrimary()) {
                continue;
            }

            $parts = array_map(
                static fn (IndexPart $part): string => $quote($part->column),
                $index->parts,
            );
            $target->exec(
                'CREATE ' . ($index->unique ? 'UNIQUE ' : '') . 'INDEX '
                . $quote($index->name) . ' ON ' . $quote($table->name) . ' (' . implode(', ', $parts) . ')',
            );
        }
    }

    private function copyRows(PDO $target, Table $table): void
    {
        $quote = static fn (string $identifier): string => '"' . str_replace('"', '""', $identifier) . '"';
        $columns = array_values(array_filter($table->columns, static fn (Column $column): bool => !$column->generated));

        if ($columns === []) {
            return;
        }

        $sourceQuote = $this->driver->quote(...);
        $sourceColumnSql = implode(', ', array_map(static fn (Column $column): string => $sourceQuote($column->name), $columns));
        $targetColumnSql = implode(', ', array_map(static fn (Column $column): string => $quote($column->name), $columns));
        $source = $this->source->query(
            'SELECT ' . $sourceColumnSql . ' FROM ' . $sourceQuote($table->schema) . '.' . $sourceQuote($table->name),
        );
        $insert = $target->prepare(
            'INSERT INTO ' . $quote($table->name) . ' (' . $targetColumnSql . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')',
        );

        while (($row = $source->fetch(PDO::FETCH_ASSOC)) !== false) {
            $insert->execute(array_values($row));
        }
    }

    private function isAutoIncrement(Table $table, string $column): bool
    {
        return $table->column($column)?->autoIncrement === true;
    }

    private function type(Column $column): string
    {
        $type = strtolower($column->rawType);

        if (str_contains($type, 'int') || str_contains($type, 'bool') || str_contains($type, 'serial')) {
            return 'INTEGER';
        }

        if (str_contains($type, 'real') || str_contains($type, 'float') || str_contains($type, 'double')) {
            return 'REAL';
        }

        if (str_contains($type, 'blob') || str_contains($type, 'binary') || str_contains($type, 'bytea')) {
            return 'BLOB';
        }

        if (str_contains($type, 'decimal') || str_contains($type, 'numeric') || str_contains($type, 'money')) {
            return 'NUMERIC';
        }

        return 'TEXT';
    }
}
