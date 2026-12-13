<?php

declare(strict_types=1);

namespace Cobalt\Db\Sql;

final class SqlResult
{
    /**
     * @param list<string> $columns
     * @param list<list<mixed>> $rows
     */
    public function __construct(
        public readonly array $columns,
        public readonly array $rows,
        public readonly int $affected,
        public readonly float $durationMs,
        public readonly ?string $error = null,
        public readonly bool $truncated = false,
        public readonly ?string $errorSqlState = null,
        public readonly ?string $errorDriverCode = null,
    ) {
    }

    public function hasRows(): bool
    {
        return $this->columns !== [];
    }
}
