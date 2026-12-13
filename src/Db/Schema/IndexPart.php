<?php

declare(strict_types=1);

namespace Cobalt\Db\Schema;

final class IndexPart
{
    public function __construct(
        public readonly string $column,
        public readonly ?int $subPart = null,
        public readonly ?string $expression = null,
    ) {
    }
}
