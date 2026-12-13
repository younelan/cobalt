<?php

declare(strict_types=1);

namespace Cobalt\Db\Query;

use Cobalt\Db\Schema\Schema;
use RuntimeException;

/**
 * Maps a simple INSERT/UPDATE/DELETE statement back into the visual action form.
 * Expressions, subqueries, OR groups and multi-row INSERTs are deliberately rejected.
 */
final class QueryActionParser
{
    public function __construct(private readonly Schema $schema)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function parse(string $sql): array
    {
        $sql = trim($sql);
        $sql = rtrim($sql, ';');

        if (preg_match('/^insert\b/i', $sql) === 1) {
            return $this->insert($sql);
        }

        if (preg_match('/^update\b/i', $sql) === 1) {
            return $this->update($sql);
        }

        if (preg_match('/^delete\b/i', $sql) === 1) {
            return $this->delete($sql);
        }

        throw new RuntimeException('Only simple INSERT, UPDATE and DELETE statements can be opened in this designer.');
    }

    /**
     * @return array<string, mixed>
     */
    private function insert(string $sql): array
    {
        if (preg_match('/^insert\s+into\s+([`"\[\]\w.$-]+)\s*\(([^)]*)\)\s*values\s*\(([^)]*)\)\s*$/is', $sql, $match) !== 1) {
            throw new RuntimeException('This INSERT could not be mapped to the designer. Use the SQL tab.');
        }

        $table = $this->table($match[1]);
        $columns = $this->columns($match[2], $table);
        $values = $this->split($match[3]);

        if (count($columns) !== count($values)) {
            throw new RuntimeException('The INSERT column and value counts do not match.');
        }

        $spec = ['type' => QueryType::INSERT, 'table' => $table, 'values' => []];

        foreach ($columns as $index => $column) {
            $this->column($table, $column);
            [$value, $isNull] = $this->value($values[$index]);
            $spec['values'][] = ['column' => $column, 'value' => $value, 'is_null' => $isNull];
        }

        return $spec;
    }

    /**
     * @return array<string, mixed>
     */
    private function update(string $sql): array
    {
        if (preg_match('/^update\s+([`"\[\]\w.$-]+)\s+set\s+(.+?)(?:\s+where\s+(.+))?$/is', $sql, $match) !== 1) {
            throw new RuntimeException('This UPDATE could not be mapped to the designer. Use the SQL tab.');
        }

        $table = $this->table($match[1]);
        $spec = ['type' => QueryType::UPDATE, 'table' => $table, 'values' => [], 'where' => [], 'match' => 'all'];

        foreach ($this->split($match[2]) as $assignment) {
            if (preg_match('/^\s*([`"\[\]\w$]+)\s*=\s*(.+?)\s*$/s', $assignment, $pair) !== 1) {
                throw new RuntimeException('Only simple column = value changes can be mapped.');
            }

            $column = $this->identifier($pair[1]);
            $this->column($table, $column);
            [$value, $isNull] = $this->value($pair[2]);
            $spec['values'][] = ['column' => $column, 'value' => $value, 'is_null' => $isNull];
        }

        if ($spec['values'] === []) {
            throw new RuntimeException('The UPDATE has no recognisable values.');
        }

        $this->where($spec, $table, $match[3] ?? '');

        return $spec;
    }

    /**
     * @return array<string, mixed>
     */
    private function delete(string $sql): array
    {
        if (preg_match('/^delete\s+from\s+([`"\[\]\w.$-]+)(?:\s+where\s+(.+))?$/is', $sql, $match) !== 1) {
            throw new RuntimeException('This DELETE could not be mapped to the designer. Use the SQL tab.');
        }

        $table = $this->table($match[1]);
        $spec = ['type' => QueryType::DELETE, 'table' => $table, 'where' => [], 'match' => 'all'];
        $this->where($spec, $table, $match[2] ?? '');

        return $spec;
    }

    /**
     * @param array<string, mixed> $spec
     */
    private function where(array &$spec, string $table, string $where): void
    {
        $where = trim($where);

        if ($where === '') {
            return;
        }

        if (preg_match('/\bor\b/i', $where) === 1) {
            throw new RuntimeException('OR conditions cannot be mapped to the designer yet.');
        }

        foreach ($this->splitWhere($where) as $condition) {
            if (preg_match('/^\s*([`"\[\]\w$]+)\s*(is\s+not\s+null|is\s+null|not\s+like|like|>=|<=|<>|!=|=|>|<)\s*(.*?)\s*$/is', $condition, $match) !== 1) {
                throw new RuntimeException('Unsupported WHERE condition: ' . $condition);
            }

            $column = $this->identifier($match[1]);
            $this->column($table, $column);
            $operator = strtoupper(preg_replace('/\s+/', ' ', $match[2]) ?? $match[2]);
            $entry = ['column' => $column, 'operator' => $operator, 'value' => ''];

            if ($operator !== 'IS NULL' && $operator !== 'IS NOT NULL') {
                [$value] = $this->value($match[3]);
                $entry['value'] = $value ?? '';
            }

            $spec['where'][] = $entry;
        }
    }

    /**
     * @return list<string>
     */
    private function columns(string $list, string $table): array
    {
        $columns = [];

        foreach ($this->split($list) as $column) {
            $columns[] = $this->identifier($column);
        }

        return $columns;
    }

    private function table(string $name): string
    {
        $name = $this->identifier($name);
        $parts = explode('.', $name);
        $table = end($parts);

        if ($this->schema->table($table) === null) {
            throw new RuntimeException('Unknown table: ' . $table);
        }

        return $table;
    }

    private function column(string $table, string $column): void
    {
        if ($this->schema->table($table)?->column($column) === null) {
            throw new RuntimeException('Unknown column: ' . $column);
        }
    }

    private function identifier(string $value): string
    {
        return trim(str_replace(['`', '"', '[', ']'], '', trim($value)));
    }

    /**
     * @return array{0: ?string, 1: bool}
     */
    private function value(string $value): array
    {
        $value = trim($value);

        if (strcasecmp($value, 'NULL') === 0) {
            return [null, true];
        }

        if (strlen($value) >= 2 && $value[0] === "'" && str_ends_with($value, "'")) {
            return [str_replace(["''", "\\'"], ["'", "'"], substr($value, 1, -1)), false];
        }

        if (is_numeric($value)) {
            return [$value, false];
        }

        throw new RuntimeException('Unsupported value expression: ' . $value);
    }

    /**
     * @return list<string>
     */
    private function split(string $list): array
    {
        return $this->splitTopLevel($list, ',');
    }

    /**
     * @return list<string>
     */
    private function splitWhere(string $where): array
    {
        return $this->splitTopLevel($where, 'AND');
    }

    /**
     * @return list<string>
     */
    private function splitTopLevel(string $value, string $separator): array
    {
        $parts = [];
        $buffer = '';
        $depth = 0;
        $quote = null;
        $length = strlen($value);
        $separatorLength = strlen($separator);

        for ($index = 0; $index < $length; $index++) {
            $char = $value[$index];

            if ($quote !== null) {
                $buffer .= $char;

                if ($char === $quote) {
                    if ($index + 1 < $length && $value[$index + 1] === $quote) {
                        $buffer .= $value[++$index];
                    } else {
                        $quote = null;
                    }
                }

                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $buffer .= $char;
                continue;
            }

            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth = max(0, $depth - 1);
            }

            if ($depth === 0 && strcasecmp(substr($value, $index, $separatorLength), $separator) === 0
                && ($separator !== 'AND' || ($index === 0 || !ctype_alnum($value[$index - 1])))
                && ($separator !== 'AND' || $index + $separatorLength >= $length || !ctype_alnum($value[$index + $separatorLength]))) {
                $parts[] = trim($buffer);
                $buffer = '';
                $index += $separatorLength - 1;
                continue;
            }

            $buffer .= $char;
        }

        $parts[] = trim($buffer);

        return array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));
    }
}
