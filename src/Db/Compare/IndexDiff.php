<?php

declare(strict_types=1);

namespace Cobalt\Db\Compare;

use Cobalt\Db\Schema\Index;

final class IndexDiff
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
        public readonly ?Index $left,
        public readonly ?Index $right,
        public readonly array $differences = [],
    ) {
    }

    /**
     * @return list<string>
     */
    public function details(): array
    {
        $details = [];

        foreach ($this->differences as $difference) {
            $details[] = match ($difference) {
                'unique' => 'unique: ' . ($this->left?->unique ? 'YES' : 'NO') . ' → ' . ($this->right?->unique ? 'YES' : 'NO'),
                'type' => 'type: ' . ($this->left?->type ?? '?') . ' → ' . ($this->right?->type ?? '?'),
                'columns' => 'columns: ' . implode(', ', $this->left?->columnNames ?? []) . ' → ' . implode(', ', $this->right?->columnNames ?? []),
                default => $difference,
            };
        }

        return $details;
    }
}
