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

            $expressionAst = $row['expression'] ?? null;

            if (is_string($expressionAst)) {
                $decoded = json_decode($expressionAst, true);
                $expressionAst = is_array($decoded) ? $decoded : null;
            }

            if (is_array($expressionAst)) {
                $alias = trim((string) ($row['alias'] ?? ''));

                if ($alias === '') {
                    throw new RuntimeException('Give the calculated field a name.');
                }

                $fields[] = [
                    'table' => '',
                    'column' => '',
                    'alias' => $alias,
                    'expression' => $expressionAst,
                    'expression_sql' => $this->calculated($expressionAst, $tables),
                    'sort' => in_array(strtolower((string) ($row['sort'] ?? '')), ['asc', 'desc'], true) ? strtolower((string) $row['sort']) : '',
                    'show' => (string) ($row['show'] ?? '') !== '',
                    'criteria' => '',
                    'aggregate' => '',
                ];
                continue;
            }

            $tableName = (string) ($row['table'] ?? '');
            $columnName = (string) ($row['column'] ?? '');
            $aggregate = strtoupper(trim((string) ($row['aggregate'] ?? '')));

            if (($columnName === '' && $aggregate !== 'COUNT') || ($columnName === '' && $tableName === '')) {
                continue;
            }

            if ($tableName === '') {
                $tableName = $names[0];
            }

            if (!isset($tables[$tableName])) {
                throw new RuntimeException('Field table is not selected: ' . $tableName);
            }

            if ($columnName !== '*' && $tables[$tableName]->column($columnName) === null) {
                throw new RuntimeException('Unknown column: ' . $tableName . '.' . $columnName);
            }

            $sort = strtolower((string) ($row['sort'] ?? ''));
            $criteria = trim((string) ($row['criteria'] ?? ''));

            if (!in_array($aggregate, ['', 'COUNT', 'SUM', 'AVG', 'MIN', 'MAX'], true)) {
                throw new RuntimeException('Unknown aggregate: ' . $aggregate);
            }

            if ($columnName === '*' && $aggregate !== 'COUNT') {
                throw new RuntimeException('Only COUNT can use *.');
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
            $label = isset($field['alias']) && $field['alias'] !== ''
                ? $field['alias']
                : ($field['column'] === '*' ? 'count' : $field['table'] . '.' . $field['column']);
            $expression = $field['expression_sql'] ?? $this->expression($field);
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

        $filterSql = $this->filters((array) ($spec['filters'] ?? []), $tables);

        if ($filterSql !== '' && $conditions !== []) {
            $sql .= "\nWHERE " . $filterSql . ' AND (' . implode($match, $conditions) . ')';
        } elseif ($filterSql !== '') {
            $sql .= "\nWHERE " . $filterSql;
        } elseif ($conditions !== []) {
            $sql .= "\nWHERE " . implode($match, $conditions);
        }

        if ($aggregated) {
            $group = [];

            foreach ($visible as $field) {
                if ($field['aggregate'] === '') {
                    $group[] = $field['expression_sql'] ?? $this->columnRef($field['table'], $field['column']);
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
                $order[] = ($field['expression_sql'] ?? $this->expression($field)) . ' ' . strtoupper($field['sort']);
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
     * @param array<string, mixed> $ast
     * @param array<string, \Cobalt\Db\Schema\Table> $tables
     */
    private function calculated(array $ast, array $tables): string
    {
        $kind = (string) ($ast['kind'] ?? '');

        if ($kind === 'concat') {
            $parts = [];

            foreach ((array) ($ast['parts'] ?? []) as $part) {
                if (is_array($part) && isset($part['field']) && is_array($part['field'])) {
                    $parts[] = $this->calculatedField($part['field'], $tables);
                } elseif (is_array($part) && array_key_exists('text', $part)) {
                    $parts[] = $this->quoteValue((string) $part['text']);
                }
            }

            if (count($parts) < 2) {
                throw new RuntimeException('Add at least two pieces to the calculated text.');
            }

            return 'CONCAT(' . implode(', ', $parts) . ')';
        }

        if ($kind === 'round') {
            $field = $this->calculatedField((array) ($ast['field'] ?? []), $tables);
            $decimals = max(0, min(6, (int) ($ast['decimals'] ?? 2)));

            return 'ROUND(' . $field . ', ' . $decimals . ')';
        }

        if ($kind === 'case') {
            $field = $this->calculatedField((array) ($ast['field'] ?? []), $tables);
            $operator = strtoupper(trim((string) ($ast['operator'] ?? '=')));
            $operators = ['=', '<>', '!=', '>', '>=', '<', '<=', 'LIKE'];

            if (!in_array($operator, $operators, true)) {
                throw new RuntimeException('Choose a valid comparison.');
            }

            $then = $this->quoteValue((string) ($ast['then'] ?? ''));
            $else = $this->quoteValue((string) ($ast['else'] ?? ''));

            return 'CASE WHEN ' . $field . ' ' . $operator . ' ' . $this->quoteValue((string) ($ast['value'] ?? '')) . ' THEN ' . $then . ' ELSE ' . $else . ' END';
        }

        throw new RuntimeException('Unknown calculated field type.');
    }

    /**
     * @param array<string, mixed> $ref
     * @param array<string, \Cobalt\Db\Schema\Table> $tables
     */
    private function calculatedField(array $ref, array $tables): string
    {
        $table = (string) ($ref['table'] ?? '');
        $column = (string) ($ref['column'] ?? '');

        if (!isset($tables[$table]) || $tables[$table]->column($column) === null) {
            throw new RuntimeException('Choose a valid field for the calculated field.');
        }

        return $this->columnRef($table, $column);
    }

    /**
     * @param array<string, mixed> $group
     * @param array<string, \Cobalt\Db\Schema\Table> $tables
     */
    private function filters(array $group, array $tables, int $depth = 0): string
    {
        if ($depth > 10) {
            throw new RuntimeException('Filters are nested too deeply.');
        }

        $rules = is_array($group['rules'] ?? null) ? $group['rules'] : [];
        $parts = [];
        $match = ($group['match'] ?? 'all') === 'any' ? ' OR ' : ' AND ';

        foreach ($rules as $rule) {
            if (!is_array($rule)) {
                continue;
            }

            if (($rule['kind'] ?? 'rule') === 'group') {
                $nested = $this->filters($rule, $tables, $depth + 1);
                if ($nested !== '') {
                    $parts[] = '(' . $nested . ')';
                }
                continue;
            }

            $table = (string) ($rule['table'] ?? '');
            $column = (string) ($rule['column'] ?? '');
            $operator = strtoupper(trim((string) ($rule['operator'] ?? '=')));
            $operators = ['=', '<>', '!=', '>', '>=', '<', '<=', 'LIKE', 'NOT LIKE', 'IS NULL', 'IS NOT NULL'];

            if (!isset($tables[$table]) || $tables[$table]->column($column) === null) {
                throw new RuntimeException('Choose a valid filter field.');
            }

            if (!in_array($operator, $operators, true)) {
                throw new RuntimeException('Choose a valid filter operator.');
            }

            $left = $this->columnRef($table, $column);

            if ($operator === 'IS NULL' || $operator === 'IS NOT NULL') {
                $parts[] = '(' . $left . ' ' . $operator . ')';
                continue;
            }

            $value = (string) ($rule['value'] ?? '');
            $parts[] = '(' . $left . ' ' . $operator . ' ' . $this->quoteValue($value) . ')';
        }

        return $parts === [] ? '' : implode($match, $parts);
    }

    private function quoteValue(string $value): string
    {
        if (preg_match('/^-?\d+(?:\.\d+)?$/', $value) === 1) {
            return $value;
        }

        return "'" . str_replace("'", "''", $value) . "'";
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
        if ($field['column'] === '*' && $field['aggregate'] === 'COUNT') {
            return 'COUNT(*)';
        }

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
