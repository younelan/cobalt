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

    /**
     * Human-readable change badges for the summary and detail pages.
     *
     * @return list<array{label: string, tone: string}>
     */
    public function changes(): array
    {
        $changes = [];
        $this->collectChanges($changes, 'column', $this->columns);
        $this->collectChanges($changes, 'index', $this->indexes);
        $this->collectChanges($changes, 'foreign key', $this->foreignKeys);

        return $changes;
    }

    /**
     * @param list<array{label: string, tone: string}> $changes
     * @param list<ColumnDiff|IndexDiff|ForeignKeyDiff> $items
     */
    private function collectChanges(array &$changes, string $noun, array $items): void
    {
        $add = 0;
        $remove = 0;
        $changed = 0;

        foreach ($items as $item) {
            match ($item->status) {
                self::MISSING_RIGHT => $add++,
                self::MISSING_LEFT => $remove++,
                'changed' => $changed++,
                default => null,
            };
        }

        if ($add > 0) {
            $changes[] = ['label' => $add . ' ' . $noun . ($add === 1 ? '' : 's') . ' to add', 'key' => '{count} ' . $noun . '(s) to add', 'count' => $add, 'tone' => 'ok'];
        }

        if ($remove > 0) {
            $changes[] = ['label' => $remove . ' ' . $noun . ($remove === 1 ? '' : 's') . ' to remove', 'key' => '{count} ' . $noun . '(s) to remove', 'count' => $remove, 'tone' => 'danger'];
        }

        if ($changed > 0) {
            $changes[] = ['label' => $changed . ' ' . $noun . ($changed === 1 ? '' : 's') . ' changed', 'key' => '{count} ' . $noun . '(s) changed', 'count' => $changed, 'tone' => 'warn'];
        }
    }
}
