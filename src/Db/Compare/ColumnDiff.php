<?php

declare(strict_types=1);

namespace Cobalt\Db\Compare;

use Cobalt\Db\Schema\Column;

final class ColumnDiff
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
        public readonly ?Column $left,
        public readonly ?Column $right,
        public readonly array $differences = [],
    ) {
    }

    /**
     * Human-readable difference lines with actual values.
     *
     * @return list<string>
     */
    public function details(): array
    {
        $details = [];

        foreach ($this->differences as $difference) {
            $details[] = match ($difference) {
                'type' => 'type: ' . ($this->left?->rawType ?? '?') . ' → ' . ($this->right?->rawType ?? '?'),
                'nullable' => 'nullable: ' . self::yesNo($this->left?->nullable) . ' → ' . self::yesNo($this->right?->nullable),
                'default' => 'default: ' . self::value($this->left?->default) . ' → ' . self::value($this->right?->default),
                'auto_increment' => 'auto increment: ' . self::yesNo($this->left?->autoIncrement) . ' → ' . self::yesNo($this->right?->autoIncrement),
                'generated' => 'generated: ' . self::yesNo($this->left?->generated) . ' → ' . self::yesNo($this->right?->generated),
                default => $difference,
            };
        }

        return $details;
    }

    private static function yesNo(?bool $value): string
    {
        return $value === true ? 'YES' : 'NO';
    }

    private static function value(?string $value): string
    {
        return $value === null ? 'NULL' : $value;
    }
}
