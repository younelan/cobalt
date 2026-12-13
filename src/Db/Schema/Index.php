<?php

declare(strict_types=1);

namespace Cobalt\Db\Schema;

final class Index
{
    /**
     * @param list<IndexPart> $parts
     */
    public function __construct(
        public readonly string $name,
        public readonly bool $unique,
        public readonly string $type,
        public readonly array $parts,
    ) {
    }

    public function isPrimary(): bool
    {
        return $this->name === 'PRIMARY';
    }

    /**
     * @return list<string>
     */
    public function columnNames(): array
    {
        return array_map(static fn (IndexPart $part): string => $part->column, $this->parts);
    }
}
