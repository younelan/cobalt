<?php

declare(strict_types=1);

namespace Cobalt\Db\Query;

use Cobalt\Db\Driver\Driver;
use Cobalt\Db\Schema\Schema;
use RuntimeException;

/**
 * Builds a single SELECT from the visual builder spec. Identifiers are validated against the
 * schema and quoted; criteria are Access-style expressions ("&gt; 5", "LIKE '%x%'", "IS NULL")
 * and are appended after the quoted column with no semicolons allowed.
 */
final class QueryBuilder
{
    /** @var array<string, \Cobalt\Db\Schema\Table> */
    private array $tables = [];

    public function __construct(private readonly Driver $driver, private readonly Schema $schema)
    {
    }

    /**
     * @param array<string, mixed> $spec
     * @return array{sql: string, columns: list<string>}
     */
    public function build(array $spec): array
    {
        $type = (string) ($spec['type'] ?? QueryType::SELECT);

        if (!QueryType::designable($type)) {
            throw new RuntimeException('The visual design supports SELECT queries only.');
        }

        $tableSpec = $spec['tables'] ?? [];

        if (!is_array($tableSpec) || $tableSpec === []) {
            throw new RuntimeException('Choose at least one table.');
        }

        $tableMap = [];

        if (array_is_list($tableSpec)) {
            foreach ($tableSpec as $name) {
                $name = trim((string) $name);

                if ($name !== '') {
                    $tableMap[$name] = $name;
                }
            }
        } else {
            foreach ($tableSpec as $alias => $name) {
                $alias = trim((string) $alias);
                $name = trim((string) $name);

                if ($alias !== '' && $name !== '') {
                    $tableMap[$alias] = $name;
                }
            }
        }

        if ($tableMap === []) {
            throw new RuntimeException('Choose at least one table.');
        }

        $tables = [];

        foreach ($tableMap as $alias => $name) {
            $table = $this->schema->table($name);

            if ($table === null) {
                throw new RuntimeException('Unknown table: ' . $name);
            }

            $tables[$alias] = $table;
        }

        $this->tables = $tables;
        $names = array_keys($tables);

        $fields = [];

        foreach ((array) ($spec['fields'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }

            $tableName = (string) ($row['table'] ?? '');
            $columnName = (string) ($row['column'] ?? '');

            if ($tableName === '' || $columnName === '') {
                continue;
            }

            if (!isset($tables[$tableName])) {
                throw new RuntimeException('Field table is not selected: ' . $tableName);
            }

            if ($tables[$tableName]->column($columnName) === null) {
                throw new RuntimeException('Unknown column: ' . $tableName . '.' . $columnName);
            }

            $sort = strtolower((string) ($row['sort'] ?? ''));
            $criteria = trim((string) ($row['criteria'] ?? ''));
            $aggregate = strtoupper(trim((string) ($row['aggregate'] ?? '')));

            if (!in_array($aggregate, ['', 'COUNT', 'SUM', 'AVG', 'MIN', 'MAX'], true)) {
                throw new RuntimeException('Unknown aggregate: ' . $aggregate);
            }

            if (str_contains($criteria, ';')) {
                throw new RuntimeException('Criteria cannot contain a semicolon.');
            }

            $fields[] = [
                'table' => $tableName,
                'column' => $columnName,
                'sort' => in_array($sort, ['asc', 'desc'], true) ? $sort : '',
                'show' => (string) ($row['show'] ?? '') !== '',
                'criteria' => $criteria,
                'aggregate' => $aggregate,
            ];
        }

        $visible = array_values(array_filter($fields, static fn (array $field): bool => $field['show']));

        if ($visible === []) {
            throw new RuntimeException('Add at least one visible field.');
        }

        $distinct = (bool) ($spec['distinct'] ?? false);
        $select = [];
        $columns = [];
        $aggregated = false;

        foreach ($visible as $field) {
            $label = $field['table'] . '.' . $field['column'];
            $expression = $this->expression($field);
            $aggregated = $aggregated || $field['aggregate'] !== '';
            $select[] = $expression . ' AS ' . $this->driver->quote($label);
            $columns[] = $label;
        }

        $from = array_shift($names);
        $sql = 'SELECT ' . ($distinct ? 'DISTINCT ' : '') . implode(', ', $select)
            . "\nFROM " . $this->tableRef($from) . ' AS ' . $this->driver->quote($from);
        $joined = [$from => true];
        $customJoins = $this->customJoins((array) ($spec['joins'] ?? []), $tables);
        $noAuto = array_map('strval', (array) ($spec['no_auto_joins'] ?? []));

        foreach ($names as $name) {
            $join = $this->joinFor($name, $joined);
            $custom = $this->customJoinFor($name, $joined, $customJoins);

            if ($custom !== null) {
                $sql .= "\n" . $custom['type'] . ' JOIN ' . $this->tableRef($name) . ' AS ' . $this->driver->quote($name) . ' ON ' . $custom['on'];
            } elseif (in_array($name, $noAuto, true)) {
                $sql .= "\nCROSS JOIN " . $this->tableRef($name) . ' AS ' . $this->driver->quote($name);
            } elseif ($join !== null) {
                $sql .= "\nINNER JOIN " . $this->tableRef($name) . ' AS ' . $this->driver->quote($name) . ' ON ' . $join;
            } else {
                $sql .= "\nCROSS JOIN " . $this->tableRef($name) . ' AS ' . $this->driver->quote($name);
            }

            $joined[$name] = true;
        }

        $conditions = [];
        $having = [];
        $match = ($spec['match'] ?? 'all') === 'any' ? ' OR ' : ' AND ';

        foreach ($fields as $field) {
            if ($field['criteria'] === '') {
                continue;
            }

            $condition = '(' . $this->expression($field) . ' ' . $field['criteria'] . ')';

            if ($field['aggregate'] !== '') {
                $having[] = $condition;
            } else {
                $conditions[] = $condition;
            }
        }

        if ($conditions !== []) {
            $sql .= "\nWHERE " . implode($match, $conditions);
        }

        if ($aggregated) {
            $group = [];

            foreach ($visible as $field) {
                if ($field['aggregate'] === '') {
                    $group[] = $this->columnRef($field['table'], $field['column']);
                }
            }

            if ($group !== []) {
                $sql .= "\nGROUP BY " . implode(', ', $group);
            }
        }

        if ($having !== []) {
            $sql .= "\nHAVING " . implode($match, $having);
        }

        $order = [];

        foreach ($fields as $field) {
            if ($field['sort'] !== '') {
                $order[] = $this->expression($field) . ' ' . strtoupper($field['sort']);
            }
        }

        if ($order !== []) {
            $sql .= "\nORDER BY " . implode(', ', $order);
        }

        $limit = (int) ($spec['limit'] ?? 500);
        $limit = max(1, min(1000, $limit));
        $sql .= "\nLIMIT " . $limit;

        return ['sql' => $sql, 'columns' => $columns];
    }

    /**
     * @param array<string, bool> $joined
     */
    private function joinFor(string $name, array $joined): ?string
    {
        foreach ($this->schema->table($name)?->foreignKeys ?? [] as $key) {
            if (isset($joined[$key->referencedTable])) {
                return $this->columnRef($name, $key->columns[0])
                    . ' = ' . $this->columnRef($key->referencedTable, $key->referencedColumns[0]);
            }
        }

        foreach (array_keys($joined) as $other) {
            foreach ($this->schema->table($other)?->foreignKeys ?? [] as $key) {
                if ($key->referencedTable === $name) {
                    return $this->columnRef($other, $key->columns[0])
                        . ' = ' . $this->columnRef($name, $key->referencedColumns[0]);
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $field
     */
    private function expression(array $field): string
    {
        $ref = $this->columnRef($field['table'], $field['column']);

        return $field['aggregate'] !== '' ? $field['aggregate'] . '(' . $ref . ')' : $ref;
    }

    /**
     * @param array<int, mixed> $rows
     * @param array<string, \Cobalt\Db\Schema\Table> $tables
     * @param list<string> $names
     * @return list<array{from: string, columns: list<string>, to: string, toColumns: list<string>, type: string}>
     */
    private function customJoins(array $rows, array $tables): array
    {
        $joins = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $joinFrom = (string) ($row['from'] ?? '');
            $to = (string) ($row['to'] ?? '');
            $columns = array_values(array_filter(array_map('strval', (array) ($row['columns'] ?? []))));
            $toColumns = array_values(array_filter(array_map('strval', (array) ($row['toColumns'] ?? []))));
            $type = strtoupper((string) ($row['type'] ?? 'INNER'));

            if (!isset($tables[$joinFrom]) || !isset($tables[$to]) || $columns === [] || count($columns) !== count($toColumns)) {
                throw new RuntimeException('Invalid join definition.');
            }

            if (!in_array($type, ['INNER', 'LEFT', 'RIGHT'], true)) {
                throw new RuntimeException('Unknown join type: ' . $type);
            }

            foreach ($columns as $column) {
                if ($tables[$joinFrom]->column($column) === null) {
                    throw new RuntimeException('Unknown join column: ' . $joinFrom . '.' . $column);
                }
            }

            foreach ($toColumns as $column) {
                if ($tables[$to]->column($column) === null) {
                    throw new RuntimeException('Unknown join column: ' . $to . '.' . $column);
                }
            }

            $joins[] = ['from' => $joinFrom, 'columns' => $columns, 'to' => $to, 'toColumns' => $toColumns, 'type' => $type];
        }

        return $joins;
    }

    /**
     * @param array<string, bool> $joined
     * @param list<array{from: string, columns: list<string>, to: string, toColumns: list<string>, type: string}> $joins
     * @return array{type: string, on: string}|null
     */
    private function customJoinFor(string $name, array $joined, array $joins): ?array
    {
        foreach ($joins as $join) {
            $onParts = [];

            if ($join['from'] === $name && isset($joined[$join['to']])) {
                foreach ($join['columns'] as $index => $column) {
                    $onParts[] = $this->columnRef($name, $column) . ' = ' . $this->columnRef($join['to'], $join['toColumns'][$index]);
                }

                return ['type' => $join['type'], 'on' => implode(' AND ', $onParts)];
            }

            if ($join['to'] === $name && isset($joined[$join['from']])) {
                foreach ($join['columns'] as $index => $column) {
                    $onParts[] = $this->columnRef($join['from'], $column) . ' = ' . $this->columnRef($name, $join['toColumns'][$index]);
                }

                return ['type' => $join['type'], 'on' => implode(' AND ', $onParts)];
            }
        }

        return null;
    }

    private function tableRef(string $alias): string
    {
        $table = $this->tables[$alias] ?? null;

        if ($table === null) {
            throw new RuntimeException('Unknown table alias: ' . $alias);
        }

        return $this->driver->quote($this->schema->name) . '.' . $this->driver->quote($table->name);
    }

    private function columnRef(string $table, string $column): string
    {
        return $this->driver->quote($table) . '.' . $this->driver->quote($column);
    }
}
