<?php

declare(strict_types=1);

namespace Cobalt\Db\Schema;

final class ForeignKey
{
    /**
     * @param list<string> $columns
     * @param list<string> $referencedColumns
     */
    public function __construct(
        public readonly string $name,
        public readonly array $columns,
        public readonly string $referencedSchema,
        public readonly string $referencedTable,
        public readonly array $referencedColumns,
        public readonly string $onDelete,
        public readonly string $onUpdate,
    ) {
    }
}
