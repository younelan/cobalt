<?php

declare(strict_types=1);

namespace Cobalt\Db\Schema;

/**
 * A namespace of tables. MySQL has one schema per catalog named after it; Postgres will
 * report its real schemas once that driver lands, without changing callers.
 */
final class Schema
{
    /**
     * @param list<Table> $tables
     */
    public function __construct(
        public readonly string $catalog,
        public readonly string $name,
        public readonly array $tables,
    ) {
    }

    public function table(string $name): ?Table
    {
        foreach ($this->tables as $table) {
            if ($table->name === $name) {
                return $table;
            }
        }

        return null;
    }
}
