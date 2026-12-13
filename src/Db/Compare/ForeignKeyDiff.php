<?php

declare(strict_types=1);

namespace Cobalt\Db\Compare;

use Cobalt\Db\Schema\ForeignKey;

final class ForeignKeyDiff
{
    public const IDENTICAL = 'identical';
    public const CHANGED = 'changed';
    public const MISSING_LEFT = 'missing_left';
    public const MISSING_RIGHT = 'missing_right';

    /**
     * @param list<string> $differences
     */
    public function __construct(
        public readonly string $name,
        public readonly string $status,
        public readonly ?ForeignKey $left,
        public readonly ?ForeignKey $right,
        public readonly array $differences = [],
    ) {
    }
}
