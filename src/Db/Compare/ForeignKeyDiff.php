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

    /**
     * @return list<string>
     */
    public function details(): array
    {
        $details = [];

        foreach ($this->differences as $difference) {
            $details[] = match ($difference) {
                'columns' => 'columns: ' . implode(', ', $this->left?->columns ?? []) . ' → ' . implode(', ', $this->right?->columns ?? []),
                'reference' => 'references: ' . self::reference($this->left) . ' → ' . self::reference($this->right),
                'on_delete' => 'on delete: ' . ($this->left?->onDelete ?? '?') . ' → ' . ($this->right?->onDelete ?? '?'),
                'on_update' => 'on update: ' . ($this->left?->onUpdate ?? '?') . ' → ' . ($this->right?->onUpdate ?? '?'),
                default => $difference,
            };
        }

        return $details;
    }

    private static function reference(?\Cobalt\Db\Schema\ForeignKey $key): string
    {
        return $key === null ? '?' : $key->referencedTable . '(' . implode(', ', $key->referencedColumns) . ')';
    }
}
