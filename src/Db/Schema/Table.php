<?php

declare(strict_types=1);

namespace Cobalt\Db\Schema;

final class Table
{
    /**
     * @param list<Column> $columns
     * @param list<Index> $indexes
     * @param list<ForeignKey> $foreignKeys
     */
    public function __construct(
        public readonly string $name,
        public readonly string $schema,
        public readonly string $engine,
        public readonly int $rows,
        public readonly int $bytes,
        public readonly string $comment,
        public readonly array $columns,
        public readonly array $indexes,
        public readonly array $foreignKeys,
    ) {
    }

    public function column(string $name): ?Column
    {
        foreach ($this->columns as $column) {
            if ($column->name === $name) {
                return $column;
            }
        }

        return null;
    }

    public function primaryIndex(): ?Index
    {
        foreach ($this->indexes as $index) {
            if ($index->isPrimary()) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Primary key columns in key order, which is what safe grid paging needs.
     *
     * @return list<Column>
     */
    public function primaryKeyColumns(): array
    {
        $primary = $this->primaryIndex();

        if ($primary === null) {
            return [];
        }

        $columns = [];

        foreach ($primary->columnNames() as $name) {
            $column = $this->column($name);

            if ($column !== null) {
                $columns[] = $column;
            }
        }

        return $columns;
    }
}
