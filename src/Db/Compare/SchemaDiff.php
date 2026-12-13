<?php

declare(strict_types=1);

namespace Cobalt\Db\Compare;

use Cobalt\Db\Schema\Schema;

final class SchemaDiff
{
    /**
     * @param list<TableDiff> $tables
     */
    public function __construct(
        public readonly Schema $left,
        public readonly Schema $right,
        public readonly array $tables,
    ) {
    }

    /**
     * @return array{total: int, identical: int, different: int, missing_left: int, missing_right: int}
     */
    public function counts(): array
    {
        $counts = [
            'total' => count($this->tables),
            'identical' => 0,
            'different' => 0,
            'missing_left' => 0,
            'missing_right' => 0,
        ];

        foreach ($this->tables as $table) {
            $counts[$table->status] = ($counts[$table->status] ?? 0) + 1;
        }

        return $counts;
    }

    public function table(string $name): ?TableDiff
    {
        foreach ($this->tables as $table) {
            if ($table->name === $name) {
                return $table;
            }
        }

        return null;
    }

    /**
     * @return list<TableDiff>
     */
    public function differing(): array
    {
        return array_values(array_filter(
            $this->tables,
            static fn (TableDiff $table): bool => $table->hasDifferences(),
        ));
    }
}
