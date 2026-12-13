<?php

declare(strict_types=1);

namespace Cobalt\Db\Query;

use Cobalt\Db\Import\SqlScriptParser;
use Cobalt\Db\Schema\Schema;
use RuntimeException;

/**
 * Maps a constrained SELECT back into the visual builder spec: fields, FK joins, criteria,
 * aggregates, sort and limit. Expressions, subqueries, unions and non-FK joins are rejected so
 * the SQL view can keep them as SQL-only instead of silently changing their meaning.
 */
final class QueryBuilderParser
{
    public function __construct(private readonly Schema $schema)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function parse(string $sql): array
    {
        $statements = (new SqlScriptParser())->parse($sql);

        if (count($statements) !== 1) {
            throw new RuntimeException('Design view needs exactly one SELECT statement.');
        }

        $statement = $statements[0];

        if (preg_match('/^\s*select\b/i', $statement) !== 1) {
            throw new RuntimeException('Design view only maps SELECT queries.');
        }

        $clauses = $this->clauses($statement);
        $from = $this->parseFrom($clauses['from'] ?? '');
        $tables = $from['tables'];
        $aliasMap = $from['aliases'];
        $fields = [];
        $seen = [];

        $select = $clauses['select'] ?? '';
        $distinct = false;

        if (preg_match('/^\s*distinct\b/i', $select) === 1) {
            $distinct = true;
            $select = preg_replace('/^\s*distinct\b/i', '', $select, 1) ?? $select;
        }

        foreach ($this->splitTopLevel($select) as $item) {
            $item = trim($item);

            if ($item === '') {
                continue;
            }

            $item = preg_replace('/\s+as\s+[`"\[]?[\w.$]+[`"\]]?\s*$/i', '', $item) ?? $item;

            if ($item === '*') {
                foreach ($tables as $tableName) {
                    foreach ($this->schema->table($tableName)?->columns ?? [] as $column) {
                        $this->addField($fields, $seen, $tableName, $column->name, '', '1');
                    }
                }
                continue;
            }

            if (preg_match('/^([`"\[]?[A-Za-z0-9_$]+[`"\]]?)\s*\.\s*\*$/', $item, $wildcard) === 1) {
                $alias = $this->identifier($wildcard[1]);
                $tableName = $aliasMap[$alias] ?? $alias;

                if ($this->schema->table($tableName) === null) {
                    throw new RuntimeException('Unknown table: ' . $tableName);
                }

                foreach ($this->schema->table($tableName)->columns as $column) {
                    $this->addField($fields, $seen, $tableName, $column->name, '', '1');
                }

                continue;
            }

            if (preg_match('/^(count|sum|avg|min|max)\s*\(\s*(.+?)\s*\)(?:\s+as\s+[`"\[]?[\w.$]+[`"\]]?)?$/i', $item, $match) === 1) {
                [$table, $column] = $this->fieldRef($match[2], $tables, $aliasMap);
                $this->addField($fields, $seen, $table, $column, strtoupper($match[1]), '1');
                continue;
            }

            if (preg_match('/^(.+?)(?:\s+as\s+[`"\[]?[\w.$]+[`"\]]?)?$/i', $item, $match) === 1) {
                [$table, $column] = $this->fieldRef($match[1], $tables, $aliasMap);
                $this->addField($fields, $seen, $table, $column, '', '1');
                continue;
            }

            throw new RuntimeException('Design view cannot represent the selected expression: ' . $item);
        }

        $matchMode = 'all';

        if (($clauses['where'] ?? '') !== '') {
            [$conditions, $connectors] = $this->conditions($clauses['where'], $tables, $aliasMap);

            if ($connectors !== [] && count(array_unique($connectors)) > 1) {
                throw new RuntimeException('Design view cannot represent mixed AND/OR criteria.');
            }

            $matchMode = ($connectors[0] ?? 'AND') === 'OR' ? 'any' : 'all';

            foreach ($conditions as [$table, $column, $criteria, $aggregate]) {
                $index = $this->fieldIndex($fields, $table, $column, $aggregate);

                if ($index === null) {
                    $this->addField($fields, $seen, $table, $column, $aggregate, '0');
                    $index = $this->fieldIndex($fields, $table, $column, $aggregate);
                }

                if ($index === null || ($fields[$index]['criteria'] ?? '') !== '') {
                    throw new RuntimeException('Design view cannot attach more than one criterion to ' . $table . '.' . $column . '.');
                }

                $fields[$index]['criteria'] = $criteria;
            }
        }

        if (($clauses['having'] ?? '') !== '') {
            [$conditions, $connectors] = $this->conditions($clauses['having'], $tables, $aliasMap, true);

            if ($connectors !== [] && count(array_unique($connectors)) > 1) {
                throw new RuntimeException('Design view cannot represent mixed HAVING criteria.');
            }

            foreach ($conditions as [$table, $column, $criteria, $aggregate]) {
                $index = $this->fieldIndex($fields, $table, $column, $aggregate);

                if ($index === null) {
                    $this->addField($fields, $seen, $table, $column, $aggregate, '0');
                    $index = $this->fieldIndex($fields, $table, $column, $aggregate);
                }

                if ($index === null) {
                    throw new RuntimeException('Design view cannot map the HAVING criterion.');
                }

                $fields[$index]['criteria'] = $criteria;
            }
        }

        if (($clauses['order'] ?? '') !== '') {
            foreach ($this->splitTopLevel($clauses['order']) as $item) {
                if (preg_match('/^(.*?)(?:\s+(asc|desc))?\s*$/i', $item, $match) !== 1) {
                    throw new RuntimeException('Design view cannot represent the ORDER BY clause.');
                }

                $orderField = trim($match[1]);
                $sort = isset($match[2]) ? strtolower($match[2]) : 'asc';

                if ($sort === 'asc' && preg_match('/^(.*?)\s+asc\s*$/i', $orderField, $ascMatch) === 1) {
                    $orderField = trim($ascMatch[1]);
                } elseif ($sort === 'asc' && preg_match('/^(.*?)\s+desc\s*$/i', $orderField, $descMatch) === 1) {
                    $orderField = trim($descMatch[1]);
                    $sort = 'desc';
                }

                [$table, $column] = $this->fieldRef($orderField, $tables, $aliasMap);
                $index = $this->fieldIndex($fields, $table, $column, '');

                if ($index === null) {
                    $this->addField($fields, $seen, $table, $column, '', '0');
                    $index = $this->fieldIndex($fields, $table, $column, '');
                }

                if ($index === null) {
                    throw new RuntimeException('Design view cannot map the ORDER BY field.');
                }

                $fields[$index]['sort'] = $sort === 'desc' ? 'desc' : 'asc';
            }
        }

        if ($fields === []) {
            throw new RuntimeException('Design view needs at least one field.');
        }

        $limitSql = trim($clauses['limit'] ?? '500');

        if (preg_match('/\boffset\b/i', $limitSql) === 1) {
            throw new RuntimeException('Design view cannot represent OFFSET.');
        }

        $limit = (int) ($limitSql ?: 500);

        return [
            'tables' => $tables,
            'fields' => $fields,
            'joins' => $from['joins'],
            'distinct' => $distinct,
            'match' => $matchMode,
            'limit' => max(1, min(1000, $limit)),
        ];
    }

    /**
     * @return array{select: string, from: string, where?: string, group?: string, having?: string, order?: string, limit?: string}
     */
    private function clauses(string $sql): array
    {
        $keywords = [];
        $length = strlen($sql);
        $quote = null;
        $depth = 0;

        for ($index = 0; $index < $length; $index++) {
            $char = $sql[$index];

            if ($quote !== null) {
                if ($char === $quote) {
                    if (($sql[$index + 1] ?? '') === $quote) {
                        $index++;
                    } else {
                        $quote = null;
                    }
                } elseif ($char === '\\' && $quote !== '`') {
                    $index++;
                }
                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                continue;
            }

            if ($char === '(') {
                $depth++;
                continue;
            }

            if ($char === ')') {
                $depth = max(0, $depth - 1);
                continue;
            }

            if ($depth === 0 && ctype_alpha($char)) {
                $start = $index;

                while ($index + 1 < $length && (ctype_alnum($sql[$index + 1]) || $sql[$index + 1] === '_')) {
                    $index++;
                }

                $word = strtoupper(substr($sql, $start, $index - $start + 1));

                if ($word === 'GROUP' && preg_match('/\s+BY\b/i', substr($sql, $index + 1, 16), $match) === 1) {
                    $index += strlen($match[0]);
                    $keywords['group'] = [$start, $index + 1];
                } elseif ($word === 'ORDER' && preg_match('/\s+BY\b/i', substr($sql, $index + 1, 16), $match) === 1) {
                    $index += strlen($match[0]);
                    $keywords['order'] = [$start, $index + 1];
                } elseif (in_array($word, ['FROM', 'WHERE', 'HAVING', 'LIMIT'], true)) {
                    $keywords[strtolower($word)] = [$start, $index + 1];
                }
            }
        }

        if (!isset($keywords['from'])) {
            throw new RuntimeException('Design view needs a FROM clause.');
        }

        $selectEnd = $keywords['from'][0];
        $clauses = ['select' => substr($sql, 6, $selectEnd - 6), 'from' => ''];
        $ordered = [];

        foreach ($keywords as $name => [$start, $end]) {
            if ($name !== 'from') {
                $ordered[$start] = [$name, $end];
            }
        }

        ksort($ordered);
        $fromEnd = $ordered === [] ? $length : array_key_first($ordered);
        $clauses['from'] = substr($sql, $keywords['from'][1], $fromEnd - $keywords['from'][1]);

        $positions = array_keys($ordered);

        foreach ($ordered as $start => [$name, $end]) {
            $next = $length;

            foreach ($positions as $position) {
                if ($position > $start) {
                    $next = $position;
                    break;
                }
            }

            $clauses[$name] = substr($sql, $end, $next - $end);
        }

        return $clauses;
    }

    /**
     * @return array{tables: list<string>, aliases: array<string, string>, joins: list<array{from: string, columns: list<string>, to: string, toColumns: list<string>, type: string, key: string}>}
     */
    private function parseFrom(string $from): array
    {
        $from = trim($from);
        $offset = 0;
        $tables = [];
        $aliases = [];
        $joins = [];
        $first = $this->tableRef($from, $offset);
        $tables[] = $first['table'];
        $joined = [$first['table']];
        $aliases[$first['alias']] = $first['table'];
        $aliases[$first['table']] = $first['table'];

        while ($offset < strlen($from)) {
            if (preg_match('/\G\s*(?:(inner|left|right)\s+)?join\s+/i', $from, $match, 0, $offset) !== 1) {
                throw new RuntimeException('Design view cannot parse the FROM clause.');
            }

            $offset += strlen($match[0]);
            $ref = $this->tableRef($from, $offset);

            if (in_array($ref['table'], $tables, true)) {
                throw new RuntimeException('Design view cannot represent a repeated table in the FROM clause.');
            }

            $tables[] = $ref['table'];
            $aliases[$ref['alias']] = $ref['table'];
            $aliases[$ref['table']] = $ref['table'];

            if (preg_match('/\G\s*on\s+/i', $from, $on, 0, $offset) !== 1) {
                throw new RuntimeException('Design view needs an ON clause for every join.');
            }

            $offset += strlen($on[0]);
            $conditionStart = $offset;
            $next = preg_match('/\s+(?:(?:inner|left|right)\s+)?join\s+/i', $from, $nextMatch, PREG_OFFSET_CAPTURE, $offset);
            $conditionEnd = $next === 1 ? $nextMatch[0][1] : strlen($from);
            $condition = trim(substr($from, $conditionStart, $conditionEnd - $conditionStart));
            $offset = $conditionEnd;
            $parts = $this->splitOn($condition);
            $columns = [];
            $toColumns = [];
            $pairs = [];

            foreach ($parts as $part) {
                if (preg_match('/^\s*(.+?)\s*=\s*(.+?)\s*$/', $part, $pair) !== 1) {
                    throw new RuntimeException('Design view only maps equality joins.');
                }

                [$leftTable, $leftColumn] = $this->fieldRef($pair[1], $tables, $aliases);
                [$rightTable, $rightColumn] = $this->fieldRef($pair[2], $tables, $aliases);

                if ($leftTable === $ref['table']) {
                    $columns[] = $leftColumn;
                    $toColumns[] = $rightColumn;
                } elseif ($rightTable === $ref['table']) {
                    $columns[] = $rightColumn;
                    $toColumns[] = $leftColumn;
                } else {
                    throw new RuntimeException('Design view cannot map the join direction.');
                }

                $pairs[] = [$leftTable, $leftColumn, $rightTable, $rightColumn];
            }

            $type = strtoupper(($match[1] ?? '') ?: 'INNER');
            $foreignKey = null;
            $fromName = null;
            $toName = null;
            $finalColumns = [];
            $finalTo = [];

            foreach ($joined as $other) {
                foreach ($this->schema->table($ref['table'])?->foreignKeys ?? [] as $key) {
                    if ($key->referencedTable === $other && $key->columns === $columns && $key->referencedColumns === $toColumns) {
                        $foreignKey = $key;
                        $fromName = $ref['table'];
                        $toName = $other;
                        $finalColumns = $columns;
                        $finalTo = $toColumns;
                        break 2;
                    }
                }

                foreach ($this->schema->table($other)?->foreignKeys ?? [] as $key) {
                    if ($key->referencedTable === $ref['table'] && $key->columns === $toColumns && $key->referencedColumns === $columns) {
                        $foreignKey = $key;
                        $fromName = $other;
                        $toName = $ref['table'];
                        $finalColumns = $toColumns;
                        $finalTo = $columns;
                        break 2;
                    }
                }
            }

            if ($foreignKey !== null) {
                $key = $fromName . '|' . $foreignKey->name . '|' . $toName;
            } else {
                // The visual builder supports custom joins; preserve the ON direction.
                $fromName = $pairs[0][0];
                $toName = $pairs[0][2];
                $finalColumns = array_column($pairs, 1);
                $finalTo = array_column($pairs, 3);
                $key = 'custom|' . $fromName . '|' . implode(',', $finalColumns) . '|' . $toName . '|' . implode(',', $finalTo);
            }

            $joins[] = [
                'from' => $fromName,
                'columns' => $finalColumns,
                'to' => $toName,
                'toColumns' => $finalTo,
                'type' => $type,
                'key' => $key,
            ];
            $joined[] = $ref['table'];
        }

        return ['tables' => $tables, 'aliases' => $aliases, 'joins' => $joins];
    }

    /**
     * @return array{table: string, alias: string}
     */
    private function tableRef(string $sql, int &$offset): array
    {
        if (preg_match('/\G\s*([`"\[]?[\w$]+[`"\]]?(?:\s*\.\s*[`"\[]?[\w$]+[`"\]]?)?)(?:\s+(?:as\s+)?([`"\[]?[a-z_][\w$]*[`"\]]?))?/i', $sql, $match, 0, $offset) !== 1) {
            throw new RuntimeException('Design view cannot parse a table reference.');
        }

        $offset += strlen($match[0]);
        $parts = preg_split('/\s*\.\s*/', $match[1]);
        $table = $this->identifier((string) end($parts));
        $alias = isset($match[2]) && $match[2] !== '' ? $this->identifier($match[2]) : $table;

        if (in_array(strtoupper($alias), ['INNER', 'LEFT', 'RIGHT', 'FULL', 'CROSS', 'JOIN', 'ON', 'WHERE', 'GROUP', 'ORDER', 'HAVING', 'LIMIT'], true)) {
            $offset -= strlen($match[2]) + 1;
            $alias = $table;
        }

        if ($this->schema->table($table) === null) {
            throw new RuntimeException('Unknown table: ' . $table);
        }

        return ['table' => $table, 'alias' => $alias];
    }

    /**
     * @param list<string> $tables
     * @param array<string, string> $aliases
     * @return array{0: string, 1: string}
     */
    private function fieldRef(string $ref, array $tables, array $aliases): array
    {
        $ref = trim($ref);

        if (preg_match('/^([`"\[]?[\w$]+[`"\]]?)\s*\.\s*([`"\[]?[\w$]+[`"\]]?)$/', $ref, $match) === 1) {
            $first = $this->identifier($match[1]);
            $column = $this->identifier($match[2]);
            $table = $aliases[$first] ?? $first;
        } else {
            $column = $this->identifier($ref);
            $table = count($tables) === 1 ? $tables[0] : '';
        }

        if ($table === '' || $this->schema->table($table)?->column($column) === null) {
            throw new RuntimeException('Design view cannot resolve the field ' . $ref . '.');
        }

        return [$table, $column];
    }

    /**
     * @param list<array<string, mixed>> $fields
     * @param array<string, bool> $seen
     */
    private function addField(array &$fields, array &$seen, string $table, string $column, string $aggregate, string $show): void
    {
        $key = $table . '.' . $column . '|' . $aggregate;

        if (isset($seen[$key])) {
            return;
        }

        $seen[$key] = true;
        $fields[] = [
            'table' => $table,
            'column' => $column,
            'aggregate' => $aggregate,
            'show' => $show === '1',
            'sort' => '',
            'criteria' => '',
        ];
    }

    /**
     * @param list<array<string, mixed>> $fields
     */
    private function fieldIndex(array $fields, string $table, string $column, string $aggregate): ?int
    {
        foreach ($fields as $index => $field) {
            if ($field['table'] === $table && $field['column'] === $column && ($field['aggregate'] ?? '') === $aggregate) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param list<string> $tables
     * @param array<string, string> $aliases
     * @return array{0: list<array{0: string, 1: string, 2: string, 3: string}>, 1: list<string>}
     */
    private function conditions(string $where, array $tables, array $aliases, bool $having = false): array
    {
        $parts = $this->splitConditions($where);
        $conditions = [];
        $connectors = [];

        foreach ($parts as $index => $part) {
            if ($index > 0) {
                $connectors[] = $part['connector'];
            }

            $condition = $this->stripParens(trim($part['condition']));

            if (preg_match('/^(.+?)\s*(=|<>|!=|<=|>=|<|>|not\s+like\b|like\b|is\s+not\s+null|is\s+null|not\s+in\s*\(|in\s*\()(.*)$/is', $condition, $match) !== 1) {
                throw new RuntimeException('Design view cannot map the criterion: ' . $condition);
            }

            $left = trim($match[1]);
            $aggregate = '';

            if (preg_match('/^(count|sum|avg|min|max)\s*\(\s*(.+?)\s*\)$/i', $left, $aggregateMatch) === 1) {
                $aggregate = strtoupper($aggregateMatch[1]);
                $left = $aggregateMatch[2];
            }

            [$table, $column] = $this->fieldRef($left, $tables, $aliases);
            $criteria = trim($match[2] . $match[3]);

            if ($criteria === '') {
                throw new RuntimeException('Design view cannot map an empty criterion.');
            }

            $conditions[] = [$table, $column, $criteria, $aggregate];
        }

        return [$conditions, $connectors];
    }

    /**
     * @return list<array{connector: string, condition: string}>
     */
    private function splitConditions(string $where): array
    {
        $parts = [];
        $start = 0;
        $length = strlen($where);
        $quote = null;
        $depth = 0;

        for ($index = 0; $index < $length; $index++) {
            $char = $where[$index];

            if ($quote !== null) {
                if ($char === $quote) {
                    if (($where[$index + 1] ?? '') === $quote) {
                        $index++;
                    } else {
                        $quote = null;
                    }
                }
                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                continue;
            }

            if ($char === '(') {
                $depth++;
                continue;
            }

            if ($char === ')') {
                $depth = max(0, $depth - 1);
                continue;
            }

            if ($depth === 0 && ctype_alpha($char)) {
                $wordStart = $index;

                while ($index + 1 < $length && ctype_alnum($where[$index + 1])) {
                    $index++;
                }

                $word = strtoupper(substr($where, $wordStart, $index - $wordStart + 1));

                if (in_array($word, ['AND', 'OR'], true)) {
                    $parts[] = ['connector' => $parts === [] ? '' : $word, 'condition' => substr($where, $start, $wordStart - $start)];
                    $start = $index + 1;
                }
            }
        }

        $parts[] = ['connector' => $parts === [] ? '' : 'AND', 'condition' => substr($where, $start)];

        return $parts;
    }

    private function splitTopLevel(string $text): array
    {
        $parts = [];
        $start = 0;
        $length = strlen($text);
        $quote = null;
        $depth = 0;

        for ($index = 0; $index < $length; $index++) {
            $char = $text[$index];

            if ($quote !== null) {
                if ($char === $quote) {
                    if (($text[$index + 1] ?? '') === $quote) {
                        $index++;
                    } else {
                        $quote = null;
                    }
                }
                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                continue;
            }

            if ($char === '(') {
                $depth++;
                continue;
            }

            if ($char === ')') {
                $depth = max(0, $depth - 1);
                continue;
            }

            if ($char === ',' && $depth === 0) {
                $parts[] = substr($text, $start, $index - $start);
                $start = $index + 1;
            }
        }

        $parts[] = substr($text, $start);

        return $parts;
    }

    private function splitOn(string $condition): array
    {
        $parts = [];
        $start = 0;
        $length = strlen($condition);
        $quote = null;
        $depth = 0;

        for ($index = 0; $index < $length; $index++) {
            $char = $condition[$index];

            if ($quote !== null) {
                if ($char === $quote) {
                    $quote = null;
                }
                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                continue;
            }

            if ($char === '(') {
                $depth++;
                continue;
            }

            if ($char === ')') {
                $depth = max(0, $depth - 1);
                continue;
            }

            if ($depth === 0 && ctype_alpha($char)) {
                $wordStart = $index;

                while ($index + 1 < $length && ctype_alnum($condition[$index + 1])) {
                    $index++;
                }

                if (strtoupper(substr($condition, $wordStart, $index - $wordStart + 1)) === 'AND') {
                    $parts[] = substr($condition, $start, $wordStart - $start);
                    $start = $index + 1;
                }
            }
        }

        $parts[] = substr($condition, $start);

        return $parts;
    }

    private function stripParens(string $value): string
    {
        while (str_starts_with($value, '(') && str_ends_with($value, ')')) {
            $value = trim(substr($value, 1, -1));
        }

        return $value;
    }

    private function identifier(string $value): string
    {
        return trim(str_replace(['`', '"', '[', ']'], '', $value));
    }
}
