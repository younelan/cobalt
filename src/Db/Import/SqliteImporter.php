<?php

declare(strict_types=1);

namespace Cobalt\Db\Import;

use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\Index;
use Cobalt\Db\Schema\IndexPart;
use Cobalt\Db\Schema\Table;
use Cobalt\Db\ServerConnection;
use PDO;
use RuntimeException;

/**
 * Imports tables from a SQLite file into the selected MySQL/PostgreSQL database. SQLite types are
 * mapped to portable target types; primary keys, indexes and row data are carried across.
 */
final class SqliteImporter
{
    public function __construct(
        private readonly PDO $source,
        private readonly ServerConnection $server,
        private readonly string $catalog,
        private readonly string $schema,
    ) {
    }

    /**
     * @return list<array{name: string, rows: int, columns: int}>
     */
    public function summary(): array
    {
        $tables = $this->source->query(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name",
        )->fetchAll(PDO::FETCH_COLUMN);

        $summary = [];

        foreach ($tables as $name) {
            $quoted = $this->quote($name);
            $summary[] = [
                'name' => $name,
                'rows' => (int) $this->source->query('SELECT COUNT(*) FROM ' . $quoted)->fetchColumn(),
                'columns' => count($this->columns($name)),
            ];
        }

        return $summary;
    }

    /**
     * @param list<string> $names
     */
    public function import(array $names): int
    {
        $targetSchema = $this->server->schema($this->catalog, $this->schema);
        $targets = [];

        foreach ($names as $name) {
            if ($targetSchema->table($name) !== null) {
                throw new RuntimeException('The target already has a table named ' . $name . '.');
            }

            $targets[] = $this->table($name);
        }

        $pdo = $this->server->pdo();
        $ddl = $this->server->ddl();
        $created = [];
        $postgres = $this->server->driver()->key() === 'pgsql';

        if ($postgres) {
            $pdo->beginTransaction();
        }

        try {
            foreach ($targets as $table) {
                $this->execStatements($pdo, $ddl->createTable($table)->sql);
                $created[] = $table->name;
            }

            // MySQL DDL implicitly commits, so start the data transaction after the tables exist.
            if (!$postgres) {
                $pdo->beginTransaction();
            }

            foreach ($targets as $table) {
                $this->copyRows($pdo, $table);
            }

            if ($pdo->inTransaction()) {
                $pdo->commit();
            }
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $this->cleanup($pdo, $created);
            throw $error;
        }

        return count($targets);
    }

    private function table(string $name): Table
    {
        $columns = [];
        $primary = [];

        foreach ($this->columns($name) as $position => $info) {
            $pk = (int) $info['pk'];

            if ($pk > 0) {
                $primary[$pk] = (string) $info['name'];
            }

            $type = $this->targetType((string) $info['type']);
            $columns[] = new Column(
                (string) $info['name'],
                $position,
                $type,
                'text',
                (int) $info['notnull'] === 0 && $pk === 0,
                null,
                false,
                false,
            );
        }

        ksort($primary);
        $indexes = [];

        if ($primary !== []) {
            $indexes[] = new Index('PRIMARY', true, 'BTREE', array_map(
                static fn (string $column): IndexPart => new IndexPart($column),
                array_values($primary),
            ));
        }

        foreach ($this->indexes($name) as $index) {
            if ($index->isPrimary()) {
                continue;
            }

            $indexes[] = $index;
        }

        return new Table(
            $name,
            $this->schema,
            '',
            0,
            0,
            '',
            $columns,
            $indexes,
            [],
        );
    }

    /**
     * @return list<array{cid: int|string, name: string, type: string, notnull: int|string, dflt_value: mixed, pk: int|string}>
     */
    private function columns(string $table): array
    {
        return $this->source->query('PRAGMA table_info(' . $this->quote($table) . ')')->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<Index>
     */
    private function indexes(string $table): array
    {
        $indexes = [];
        $list = $this->source->query('PRAGMA index_list(' . $this->quote($table) . ')')->fetchAll(PDO::FETCH_ASSOC);

        foreach ($list as $index) {
            if (($index['origin'] ?? '') === 'pk') {
                continue;
            }

            $parts = [];
            $info = $this->source->query('PRAGMA index_info(' . $this->quote((string) $index['name']) . ')')->fetchAll(PDO::FETCH_ASSOC);

            foreach ($info as $part) {
                $name = (string) $part['name'];
                $columnType = '';

                foreach ($this->columns($table) as $column) {
                    if ((string) $column['name'] === $name) {
                        $columnType = strtolower((string) $column['type']);
                        break;
                    }
                }

                $prefix = $this->server->driver()->key() === 'mysql'
                    && !str_contains($columnType, 'int')
                    && !str_contains($columnType, 'real')
                    && !str_contains($columnType, 'blob')
                    ? 191
                    : null;
                $parts[] = new IndexPart($name, $prefix);
            }

            if ($parts !== []) {
                $indexes[] = new Index(
                    (string) $index['name'],
                    (int) $index['unique'] === 1,
                    'BTREE',
                    $parts,
                );
            }
        }

        return $indexes;
    }

    private function copyRows(PDO $pdo, Table $table): void
    {
        $columns = array_values(array_filter($table->columns, static fn (Column $column): bool => !$column->generated));

        if ($columns === []) {
            return;
        }

        $quote = $this->server->driver()->quote(...);
        $sourceQuote = $this->quote(...);
        $target = $quote($this->schema) . '.' . $quote($table->name);
        $columnSql = implode(', ', array_map(static fn (Column $column): string => $quote($column->name), $columns));
        $sourceColumnSql = implode(', ', array_map(static fn (Column $column): string => $sourceQuote($column->name), $columns));
        $rows = $this->source->query('SELECT ' . $sourceColumnSql . ' FROM ' . $this->quote($table->name));
        $insert = $pdo->prepare(
            'INSERT INTO ' . $target . ' (' . $columnSql . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')',
        );

        while (($row = $rows->fetch(PDO::FETCH_ASSOC)) !== false) {
            $insert->execute(array_values($row));
        }

        if ($this->server->driver()->key() === 'pgsql') {
            foreach ($table->columns as $column) {
                if (!$column->autoIncrement) {
                    continue;
                }

                $lookup = $pdo->quote($this->schema . '.' . $table->name);
                $columnLookup = $pdo->quote($column->name);
                $pdo->exec(
                    'SELECT setval(pg_get_serial_sequence(' . $lookup . ', ' . $columnLookup . '), COALESCE(MAX('
                    . $quote($column->name) . '), 1)) FROM ' . $target,
                );
            }
        }
    }

    private function execStatements(PDO $pdo, string $sql): void
    {
        foreach (preg_split('/;\s*\n\s*\n/', $sql) ?: [$sql] as $statement) {
            $statement = trim($statement);

            if ($statement !== '') {
                $pdo->exec($statement);
            }
        }
    }

    /**
     * @param list<string> $created
     */
    private function cleanup(PDO $pdo, array $created): void
    {
        if ($this->server->driver()->key() === 'mysql') {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        }

        $quote = $this->server->driver()->quote(...);

        foreach (array_reverse($created) as $name) {
            $pdo->exec('DROP TABLE IF EXISTS ' . $quote($this->schema) . '.' . $quote($name) . ($this->server->driver()->key() === 'pgsql' ? ' CASCADE' : ''));
        }

        if ($this->server->driver()->key() === 'mysql') {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    private function targetType(string $type): string
    {
        $type = strtolower($type);
        $driver = $this->server->driver()->key();

        if (str_contains($type, 'int')) {
            return $driver === 'pgsql' ? 'BIGINT' : 'BIGINT';
        }

        if (str_contains($type, 'real') || str_contains($type, 'float') || str_contains($type, 'double')) {
            return $driver === 'pgsql' ? 'DOUBLE PRECISION' : 'DOUBLE';
        }

        if (str_contains($type, 'blob') || str_contains($type, 'binary')) {
            return $driver === 'pgsql' ? 'BYTEA' : 'BLOB';
        }

        if (str_contains($type, 'numeric') || str_contains($type, 'decimal') || str_contains($type, 'number')) {
            return $driver === 'pgsql' ? 'NUMERIC' : 'DECIMAL(30,10)';
        }

        return 'TEXT';
    }

    private function quote(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }
}
