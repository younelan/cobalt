<?php

declare(strict_types=1);

namespace Cobalt\Db\Ddl;

use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\ForeignKey;
use Cobalt\Db\Schema\Index;
use Cobalt\Db\Schema\IndexPart;
use Cobalt\Db\Driver\Ddl;
use Cobalt\Db\Schema\Table;

/**
 * Emits MySQL DDL from the model. Statements are values, not strings, so preview, confirm and
 * apply stay one code path (D4). Nothing here executes.
 */
final class MySqlDdl implements Ddl
{
    public function quote(string $identifier): string
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    private function tableRef(string $table, ?string $schema): string
    {
        return $schema !== null && $schema !== ''
            ? $this->quote($schema) . '.' . $this->quote($table)
            : $this->quote($table);
    }

    public function createTable(Table $table): DdlStatement
    {
        $warnings = [];
        $lines = [];

        foreach ($table->columns as $column) {
            if ($column->generated) {
                $warnings[] = sprintf(
                    'Column %s.%s is generated; its expression is not in the model yet, so it is omitted.',
                    $table->name,
                    $column->name,
                );
                continue;
            }

            $lines[] = '  ' . $this->columnDefinition($column);
        }

        $primary = $table->primaryIndex();

        if ($primary !== null) {
            $lines[] = '  PRIMARY KEY (' . $this->indexColumns($primary) . ')';
        }

        foreach ($table->indexes as $index) {
            if ($index->isPrimary()) {
                continue;
            }

            $lines[] = '  ' . $this->indexDefinition($index);
        }

        foreach ($table->foreignKeys as $foreignKey) {
            $lines[] = '  ' . $this->foreignKeyDefinition($foreignKey);
        }

        $sql = 'CREATE TABLE ' . $this->tableRef($table->name, $table->schema) . " (\n" . implode(",\n", $lines) . "\n)";
        $sql .= ' ENGINE=' . ($table->engine !== '' ? $table->engine : 'InnoDB');

        if ($table->comment !== '') {
            $sql .= ' COMMENT=' . $this->quoteLiteral($table->comment);
        }

        return new DdlStatement($sql, false, $warnings);
    }

    public function dropTable(string $table, ?string $schema = null): DdlStatement
    {
        return new DdlStatement('DROP TABLE ' . $this->tableRef($table, $schema), true);
    }

    public function addColumn(string $table, Column $column, ?string $schema = null, ?string $after = null, bool $first = false): DdlStatement
    {
        $position = $first ? ' FIRST' : ($after !== null ? ' AFTER ' . $this->quote($after) : '');

        return new DdlStatement(
            'ALTER TABLE ' . $this->tableRef($table, $schema) . ' ADD COLUMN ' . $this->columnDefinition($column) . $position,
        );
    }

    public function addColumns(string $table, array $columns, ?string $schema = null): DdlStatement
    {
        $parts = array_map(fn (Column $column): string => 'ADD COLUMN ' . $this->columnDefinition($column), $columns);

        return new DdlStatement(
            'ALTER TABLE ' . $this->tableRef($table, $schema) . ' ' . implode(', ', $parts),
        );
    }

    public function tableOptions(string $table, array $options, ?string $schema = null): DdlStatement
    {
        $parts = [];

        if (($options['engine'] ?? null) !== null && $options['engine'] !== '') {
            $parts[] = 'ENGINE=' . $options['engine'];
        }

        if (($options['collation'] ?? null) !== null && $options['collation'] !== '') {
            $parts[] = 'COLLATE=' . $options['collation'];
        }

        if (($options['comment'] ?? null) !== null) {
            $parts[] = 'COMMENT=' . $this->quoteLiteral($options['comment']);
        }

        return new DdlStatement('ALTER TABLE ' . $this->tableRef($table, $schema) . ' ' . implode(' ', $parts));
    }

    public function modifyColumn(string $table, Column $column, ?string $schema = null, ?string $after = null, bool $first = false): DdlStatement
    {
        $position = $first ? ' FIRST' : ($after !== null ? ' AFTER ' . $this->quote($after) : '');

        return new DdlStatement(
            'ALTER TABLE ' . $this->tableRef($table, $schema) . ' MODIFY COLUMN ' . $this->columnDefinition($column) . $position,
        );
    }

    public function dropColumn(string $table, string $column, ?string $schema = null): DdlStatement
    {
        return new DdlStatement(
            'ALTER TABLE ' . $this->tableRef($table, $schema) . ' DROP COLUMN ' . $this->quote($column),
            true,
        );
    }

    public function dropColumns(string $table, array $columns, ?string $schema = null): DdlStatement
    {
        $parts = array_map(fn (string $column): string => 'DROP COLUMN ' . $this->quote($column), $columns);

        return new DdlStatement(
            'ALTER TABLE ' . $this->tableRef($table, $schema) . ' ' . implode(', ', $parts),
            true,
        );
    }

    public function addIndex(string $table, Index $index, ?string $schema = null): DdlStatement
    {
        return new DdlStatement('ALTER TABLE ' . $this->tableRef($table, $schema) . ' ADD ' . $this->indexDefinition($index));
    }

    public function dropIndex(string $table, Index $index, ?string $schema = null): DdlStatement
    {
        if ($index->isPrimary()) {
            return new DdlStatement('ALTER TABLE ' . $this->tableRef($table, $schema) . ' DROP PRIMARY KEY', true);
        }

        return new DdlStatement(
            'ALTER TABLE ' . $this->tableRef($table, $schema) . ' DROP INDEX ' . $this->quote($index->name),
            true,
        );
    }

    public function addForeignKey(string $table, ForeignKey $foreignKey, ?string $schema = null): DdlStatement
    {
        return new DdlStatement(
            'ALTER TABLE ' . $this->tableRef($table, $schema) . ' ADD ' . $this->foreignKeyDefinition($foreignKey),
        );
    }

    public function dropForeignKey(string $table, ForeignKey $foreignKey, ?string $schema = null): DdlStatement
    {
        return new DdlStatement(
            'ALTER TABLE ' . $this->tableRef($table, $schema) . ' DROP FOREIGN KEY ' . $this->quote($foreignKey->name),
            true,
        );
    }

    public function columnDefinition(Column $column): string
    {
        $sql = $this->quote($column->name) . ' ' . $column->rawType;
        $sql .= $column->nullable ? ' NULL' : ' NOT NULL';

        if ($column->default !== null) {
            $sql .= ' DEFAULT ' . $this->defaultLiteral($column->default);
        }

        if ($column->autoIncrement) {
            $sql .= ' AUTO_INCREMENT';
        }

        if ($column->comment !== '') {
            $sql .= ' COMMENT ' . $this->quoteLiteral($column->comment);
        }

        return $sql;
    }

    private function indexDefinition(Index $index): string
    {
        if ($index->isPrimary()) {
            return 'PRIMARY KEY (' . $this->indexColumns($index) . ')';
        }

        $prefix = match ($index->type) {
            'FULLTEXT' => 'FULLTEXT KEY ',
            'SPATIAL' => 'SPATIAL KEY ',
            default => $index->unique ? 'UNIQUE KEY ' : 'KEY ',
        };

        return $prefix . $this->quote($index->name) . ' (' . $this->indexColumns($index) . ')';
    }

    private function indexColumns(Index $index): string
    {
        $parts = array_map(
            fn (IndexPart $part): string => $part->expression !== null
                ? '(' . $part->expression . ')'
                : $this->quote($part->column) . ($part->subPart !== null ? '(' . $part->subPart . ')' : ''),
            $index->parts,
        );

        return implode(', ', $parts);
    }

    private function foreignKeyDefinition(ForeignKey $foreignKey): string
    {
        $columns = array_map($this->quote(...), $foreignKey->columns);
        $referenced = array_map($this->quote(...), $foreignKey->referencedColumns);

        return sprintf(
            'CONSTRAINT %s FOREIGN KEY (%s) REFERENCES %s (%s) ON DELETE %s ON UPDATE %s',
            $this->quote($foreignKey->name),
            implode(', ', $columns),
            $this->quote($foreignKey->referencedTable),
            implode(', ', $referenced),
            $foreignKey->onDelete,
            $foreignKey->onUpdate,
        );
    }

    public function defaultLiteral(string $default): string
    {
        $trimmed = trim($default);
        $upper = strtoupper($trimmed);

        if ($upper === 'NULL') {
            return 'NULL';
        }

        if (in_array($upper, ['CURRENT_TIMESTAMP', 'CURRENT_TIMESTAMP()', 'NOW()', 'UUID()'], true)) {
            return $trimmed;
        }

        if (preg_match('/^-?\d+(\.\d+)?$/', $trimmed) === 1) {
            return $trimmed;
        }

        if (str_starts_with($trimmed, '(')) {
            return $trimmed;
        }

        return $this->quoteLiteral($trimmed);
    }

    private function quoteLiteral(string $value): string
    {
        return "'" . str_replace(['\\', "'"], ['\\\\', "''"], $value) . "'";
    }
}
