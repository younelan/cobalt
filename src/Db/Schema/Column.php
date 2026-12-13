<?php

declare(strict_types=1);

namespace Cobalt\Db\Schema;

/**
 * One column, keeping the raw type so DDL can be reproduced exactly. `family` is for
 * choosing widgets, never for generating SQL.
 */
final class Column
{
    public function __construct(
        public readonly string $name,
        public readonly int $position,
        public readonly string $rawType,
        public readonly string $family,
        public readonly bool $nullable,
        public readonly ?string $default,
        public readonly bool $autoIncrement,
        public readonly bool $generated,
        public readonly string $comment = '',
        public readonly ?string $collation = null,
    ) {
    }
}
