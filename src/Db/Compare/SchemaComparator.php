<?php

declare(strict_types=1);

namespace Cobalt\Db\Compare;

use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\ForeignKey;
use Cobalt\Db\Schema\Index;
use Cobalt\Db\Schema\Schema;
use Cobalt\Db\Schema\Table;

/**
 * Compares two introspected schemas. Direction is always "make right look like left".
 */
final class SchemaComparator
{
    public function compare(Schema $left, Schema $right): SchemaDiff
    {
        $names = [];

        foreach ($left->tables as $table) {
            $names[$table->name] = true;
        }

        foreach ($right->tables as $table) {
            $names[$table->name] = true;
        }

        $names = array_keys($names);
        sort($names);

        $tables = [];

        foreach ($names as $name) {
            $leftTable = $left->table($name);
            $rightTable = $right->table($name);

            $columns = $this->compareColumns($leftTable, $rightTable);
            $indexes = $this->compareIndexes($leftTable, $rightTable);
            $foreignKeys = $this->compareForeignKeys($leftTable, $rightTable);

            $status = match (true) {
                $leftTable === null => TableDiff::MISSING_LEFT,
                $rightTable === null => TableDiff::MISSING_RIGHT,
                $this->allIdentical($columns, $indexes, $foreignKeys) => TableDiff::IDENTICAL,
                default => TableDiff::DIFFERENT,
            };

            $tables[] = new TableDiff($name, $status, $leftTable, $rightTable, $columns, $indexes, $foreignKeys);
        }

        return new SchemaDiff($left, $right, $tables);
    }

    /**
     * Compare one table against another, possibly under a different name — what the classic
     * "compare with any table" dropdown did.
     */
    public function compareNamed(Table $left, ?Table $right, ?string $name = null): TableDiff
    {
        $name ??= $left->name;
        $columns = $this->compareColumns($left, $right);
        $indexes = $this->compareIndexes($left, $right);
        $foreignKeys = $this->compareForeignKeys($left, $right);

        $status = $right === null
            ? TableDiff::MISSING_RIGHT
            : ($this->allIdentical($columns, $indexes, $foreignKeys) ? TableDiff::IDENTICAL : TableDiff::DIFFERENT);

        return new TableDiff($name, $status, $left, $right, $columns, $indexes, $foreignKeys);
    }

    /**
     * @param list<ColumnDiff> $columns
     * @param list<IndexDiff> $indexes
     * @param list<ForeignKeyDiff> $foreignKeys
     */
    private function allIdentical(array $columns, array $indexes, array $foreignKeys): bool
    {
        foreach ([$columns, $indexes, $foreignKeys] as $diffs) {
            foreach ($diffs as $diff) {
                if ($diff->status !== 'identical') {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @return list<ColumnDiff>
     */
    private function compareColumns(?Table $left, ?Table $right): array
    {
        $diffs = [];

        foreach ($this->names($left?->columns, $right?->columns, static fn (Column $c): string => $c->name) as $name) {
            $leftColumn = $left?->column($name);
            $rightColumn = $right?->column($name);

            if ($leftColumn === null) {
                $diffs[] = new ColumnDiff($name, ColumnDiff::MISSING_LEFT, null, $rightColumn);
                continue;
            }

            if ($rightColumn === null) {
                $diffs[] = new ColumnDiff($name, ColumnDiff::MISSING_RIGHT, $leftColumn, null);
                continue;
            }

            $differences = $this->columnDifferences($leftColumn, $rightColumn);
            $diffs[] = new ColumnDiff(
                $name,
                $differences === [] ? ColumnDiff::IDENTICAL : ColumnDiff::CHANGED,
                $leftColumn,
                $rightColumn,
                $differences,
            );
        }

        return $diffs;
    }

    /**
     * @return list<string>
     */
    private function columnDifferences(Column $left, Column $right): array
    {
        $differences = [];

        if ($left->rawType !== $right->rawType) {
            $differences[] = 'type';
        }

        if ($left->nullable !== $right->nullable) {
            $differences[] = 'nullable';
        }

        if ($left->default !== $right->default) {
            $differences[] = 'default';
        }

        if ($left->autoIncrement !== $right->autoIncrement) {
            $differences[] = 'auto_increment';
        }

        if ($left->generated !== $right->generated) {
            $differences[] = 'generated';
        }

        return $differences;
    }

    /**
     * @return list<IndexDiff>
     */
    private function compareIndexes(?Table $left, ?Table $right): array
    {
        $diffs = [];

        foreach ($this->names($left?->indexes, $right?->indexes, static fn (Index $i): string => $i->name) as $name) {
            $leftIndex = $this->index($left, $name);
            $rightIndex = $this->index($right, $name);

            if ($leftIndex === null) {
                $diffs[] = new IndexDiff($name, IndexDiff::MISSING_LEFT, null, $rightIndex);
                continue;
            }

            if ($rightIndex === null) {
                $diffs[] = new IndexDiff($name, IndexDiff::MISSING_RIGHT, $leftIndex, null);
                continue;
            }

            $differences = [];

            if ($leftIndex->unique !== $rightIndex->unique) {
                $differences[] = 'unique';
            }

            if ($leftIndex->type !== $rightIndex->type) {
                $differences[] = 'type';
            }

            if ($leftIndex->parts != $rightIndex->parts) {
                $differences[] = 'columns';
            }

            $diffs[] = new IndexDiff(
                $name,
                $differences === [] ? IndexDiff::IDENTICAL : IndexDiff::CHANGED,
                $leftIndex,
                $rightIndex,
                $differences,
            );
        }

        return $diffs;
    }

    private function index(?Table $table, string $name): ?Index
    {
        foreach ($table?->indexes ?? [] as $index) {
            if ($index->name === $name) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @return list<ForeignKeyDiff>
     */
    private function compareForeignKeys(?Table $left, ?Table $right): array
    {
        $diffs = [];

        foreach ($this->names($left?->foreignKeys, $right?->foreignKeys, static fn (ForeignKey $f): string => $f->name) as $name) {
            $leftKey = $this->foreignKey($left, $name);
            $rightKey = $this->foreignKey($right, $name);

            if ($leftKey === null) {
                $diffs[] = new ForeignKeyDiff($name, ForeignKeyDiff::MISSING_LEFT, null, $rightKey);
                continue;
            }

            if ($rightKey === null) {
                $diffs[] = new ForeignKeyDiff($name, ForeignKeyDiff::MISSING_RIGHT, $leftKey, null);
                continue;
            }

            $differences = [];

            if ($leftKey->columns !== $rightKey->columns) {
                $differences[] = 'columns';
            }

            if ($leftKey->referencedTable !== $rightKey->referencedTable
                || $leftKey->referencedColumns !== $rightKey->referencedColumns) {
                $differences[] = 'reference';
            }

            if ($leftKey->onDelete !== $rightKey->onDelete) {
                $differences[] = 'on_delete';
            }

            if ($leftKey->onUpdate !== $rightKey->onUpdate) {
                $differences[] = 'on_update';
            }

            $diffs[] = new ForeignKeyDiff(
                $name,
                $differences === [] ? ForeignKeyDiff::IDENTICAL : ForeignKeyDiff::CHANGED,
                $leftKey,
                $rightKey,
                $differences,
            );
        }

        return $diffs;
    }

    private function foreignKey(?Table $table, string $name): ?ForeignKey
    {
        foreach ($table?->foreignKeys ?? [] as $foreignKey) {
            if ($foreignKey->name === $name) {
                return $foreignKey;
            }
        }

        return null;
    }

    /**
     * Union of names on both sides, sorted.
     *
     * @template T
     * @param list<T>|null $left
     * @param list<T>|null $right
     * @param callable(T): string $name
     * @return list<string>
     */
    private function names(?array $left, ?array $right, callable $name): array
    {
        $names = [];

        foreach ([$left ?? [], $right ?? []] as $items) {
            foreach ($items as $item) {
                $names[$name($item)] = true;
            }
        }

        $names = array_keys($names);
        sort($names);

        return $names;
    }
}
