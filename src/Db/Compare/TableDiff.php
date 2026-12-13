<?php

declare(strict_types=1);

namespace Cobalt\Db\Compare;

use Cobalt\Db\Schema\Table;

final class TableDiff
{
    public const IDENTICAL = 'identical';
    public const DIFFERENT = 'different';
    public const MISSING_LEFT = 'missing_left';
    public const MISSING_RIGHT = 'missing_right';

    /**
     * @param list<ColumnDiff> $columns
     * @param list<IndexDiff> $indexes
     * @param list<ForeignKeyDiff> $foreignKeys
     */
    public function __construct(
        public readonly string $name,
        public readonly string $status,
        public readonly ?Table $left,
        public readonly ?Table $right,
        public readonly array $columns,
        public readonly array $indexes,
        public readonly array $foreignKeys,
    ) {
    }

    public function hasDifferences(): bool
    {
        return $this->status !== self::IDENTICAL;
    }
}
