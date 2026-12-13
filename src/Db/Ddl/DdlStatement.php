<?php

declare(strict_types=1);

namespace Cobalt\Db\Ddl;

final class DdlStatement
{
    /**
     * @param list<string> $warnings
     */
    public function __construct(
        public readonly string $sql,
        public readonly bool $destructive = false,
        public readonly array $warnings = [],
    ) {
    }
}
