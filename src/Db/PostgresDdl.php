<?php

declare(strict_types=1);

namespace Cobalt\Db;

use Cobalt\Db\Ddl\DdlStatement;
use Cobalt\Db\Driver\Ddl;
use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\ForeignKey;
use Cobalt\Db\Schema\Index;
use Cobalt\Db\Schema\IndexPart;
use Cobalt\Db\Schema\Table;

/**
 * PostgreSQL DDL. Unlike MySQL, create-table can need several statements (indexes and foreign
 * keys are separate objects), so the single returned statement may contain several commands.
 */
final class PostgresDdl implements Ddl
{
    public function quote(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }

    public function createTable(Table $table): DdlStatement
    {
        $warnings = [];
        $lines = [];

        foreach ($table->columns as $column) {
            if ($column->generated) {
                $warnings[] = sprintf('Column %s is generated and was skipped.', $column->name);
                continue;
            }

            $lines[] = '  ' . $this->columnDefinition($column);
        }

        $primary = $table->primaryIndex();

        if ($primary !== null) {
            $lines[] = '  PRIMARY KEY (' . $this->indexColumns($primary) . ')';
        }

        $statements = [
            'CREATE TABLE ' . $this->tableRef($table->name, $table->schema) . " (\n" . implode(",\n", $lines) . "\n)",
        ];

        foreach ($table->indexes as $index) {
            if (!$index->isPrimary()) {
                $statements[] = $this->indexSql($table->name, $index, $table->schema);
            }
        }

        foreach ($table->foreignKeys as $foreignKey) {
            $statements[] = 'ALTER TABLE ' . $this->tableRef($table->name, $table->schema)
                . ' ADD ' . $this->foreignKeyDefinition($foreignKey);
        }

        return new DdlStatement(implode(";\n\n", $statements), false, $warnings);
    }

    public function dropTable(string $table, ?string $schema = null): DdlStatement
    {
        return new DdlStatement('DROP TABLE ' . $this->tableRef($table, $schema), true);
    }

    public function addColumn(string $table, Column $column, ?string $schema = null, ?string $after = null, bool $first = false): DdlStatement
    {
        return new DdlStatement(
            'ALTER TABLE ' . $this->tableRef($table, $schema) . ' ADD COLUMN ' . $this->columnDefinition($column),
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
        $comment = $options['comment'] ?? null;
        $value = $comment === null || $comment === '' ? 'NULL' : $this->quoteLiteral($comment);

        return new DdlStatement(
            'COMMENT ON TABLE ' . $this->tableRef($table, $schema) . ' IS ' . $value,
        );
    }

    public function modifyColumn(string $table, Column $column, ?string $schema = null, ?string $after = null, bool $first = false): DdlStatement
    {
        $reference = $this->tableRef($table, $schema);
        $name = $this->quote($column->name);
        $actions = ['ALTER COLUMN ' . $name . ' TYPE ' . $column->rawType];
        $actions[] = 'ALTER COLUMN ' . $name . ($column->nullable ? ' DROP NOT NULL' : ' SET NOT NULL');
        $actions[] = $column->default !== null
            ? 'ALTER COLUMN ' . $name . ' SET DEFAULT ' . $this->defaultLiteral($column->default)
            : 'ALTER COLUMN ' . $name . ' DROP DEFAULT';

        return new DdlStatement(
            'ALTER TABLE ' . $reference . "\n  " . implode(",\n  ", $actions),
            false,
            $column->autoIncrement ? ['Identity changes are not applied by this statement.'] : [],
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
        return new DdlStatement($this->indexSql($table, $index, $schema));
    }

    public function dropIndex(string $table, Index $index, ?string $schema = null): DdlStatement
    {
        return new DdlStatement('DROP INDEX ' . $this->tableRef($index->name, $schema), true);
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
            'ALTER TABLE ' . $this->tableRef($table, $schema) . ' DROP CONSTRAINT ' . $this->quote($foreignKey->name),
            true,
        );
    }

    public function columnDefinition(Column $column): string
    {
        $sql = $this->quote($column->name) . ' ' . $column->rawType;

        if ($column->autoIncrement) {
            $sql .= ' GENERATED BY DEFAULT AS IDENTITY';
        }

        $sql .= $column->nullable ? '' : ' NOT NULL';

        if (!$column->autoIncrement && $column->default !== null) {
            $sql .= ' DEFAULT ' . $this->defaultLiteral($column->default);
        }

        return $sql;
    }

    public function defaultLiteral(string $default): string
    {
        $trimmed = trim($default);
        $upper = strtoupper($trimmed);

        if ($upper === 'NULL') {
            return 'NULL';
        }

        if ($upper === 'TRUE' || $upper === 'FALSE') {
            return $trimmed;
        }

        if (preg_match('/^-?\d+(\.\d+)?$/', $trimmed) === 1) {
            return $trimmed;
        }

        if (str_contains($trimmed, '(') || str_contains($trimmed, '::') || str_starts_with($trimmed, "'")) {
            return $trimmed;
        }

        return "'" . str_replace("'", "''", $trimmed) . "'";
    }

    private function indexSql(string $table, Index $index, ?string $schema): string
    {
        $unique = $index->unique ? 'UNIQUE ' : '';

        return 'CREATE ' . $unique . 'INDEX ' . $this->quote($index->name)
            . ' ON ' . $this->tableRef($table, $schema)
            . ' (' . $this->indexColumns($index) . ')';
    }

    private function indexColumns(Index $index): string
    {
        return implode(', ', array_map(
            fn (IndexPart $part): string => $part->expression !== null
                ? '(' . $part->expression . ')'
                : $this->quote($part->column),
            $index->parts,
        ));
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

    private function tableRef(string $table, ?string $schema): string
    {
        return $schema !== null && $schema !== ''
            ? $this->quote($schema) . '.' . $this->quote($table)
            : $this->quote($table);
    }
}
