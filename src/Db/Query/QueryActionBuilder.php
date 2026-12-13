<?php

declare(strict_types=1);

namespace Cobalt\Db\Query;

use Cobalt\Db\Driver\Driver;
use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\Schema;
use PDO;
use RuntimeException;

/**
 * Builds and executes simple INSERT/UPDATE/DELETE statements from the visual action forms.
 * Values are always bound as parameters; the preview SQL is for display only.
 */
final class QueryActionBuilder
{
    private const OPERATORS = ['=', '<>', '!=', '>', '>=', '<', '<=', 'LIKE', 'NOT LIKE', 'IS NULL', 'IS NOT NULL'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly Driver $driver,
        private readonly Schema $schema,
    ) {
    }

    /**
     * @param array<string, mixed> $spec
     * @return array{sql: string, execution_sql: string, params: list<mixed>, warnings: list<string>, requires_all: bool}
     */
    public function build(array $spec): array
    {
        $type = (string) ($spec['type'] ?? '');
        $tableName = trim((string) ($spec['table'] ?? ''));
        $table = $this->schema->table($tableName);

        if ($table === null) {
            throw new RuntimeException('Choose a target table.');
        }

        $params = [];
        $warnings = [];
        $tableRef = $this->driver->quote($this->schema->name) . '.' . $this->driver->quote($tableName);

        if ($type === QueryType::INSERT) {
            $values = $this->values($spec, $table, $params);

            if ($values['columns'] === []) {
                throw new RuntimeException('Add at least one value.');
            }

            $execution = 'INSERT INTO ' . $tableRef . ' (' . implode(', ', array_map($this->driver->quote(...), $values['columns'])) . ') VALUES (' . implode(', ', $values['execution']) . ')';
            $sql = 'INSERT INTO ' . $tableRef . ' (' . implode(', ', array_map($this->driver->quote(...), $values['columns'])) . ') VALUES (' . implode(', ', $values['display']) . ')';

            return ['sql' => $sql, 'execution_sql' => $execution, 'params' => $values['params'], 'warnings' => [], 'requires_all' => false];
        }

        if ($type === QueryType::UPDATE || $type === QueryType::DELETE) {
            $where = $this->where($spec, $table, $params);
            $requiresAll = $where['sql'] === '';

            if ($requiresAll) {
                $warnings[] = 'No conditions: every row in this table will be affected.';
            }

            if ($type === QueryType::UPDATE) {
                $values = $this->values($spec, $table, $params);

                if ($values['columns'] === []) {
                    throw new RuntimeException('Add at least one value to update.');
                }

                $sets = [];
                $displaySets = [];

                foreach ($values['columns'] as $index => $column) {
                    $sets[] = $this->driver->quote($column) . ' = ' . $values['execution'][$index];
                    $displaySets[] = $this->driver->quote($column) . ' = ' . $values['display'][$index];
                }

                $execution = 'UPDATE ' . $tableRef . ' SET ' . implode(', ', $sets) . ($where['sql'] !== '' ? ' WHERE ' . $where['sql'] : '');
                $sql = 'UPDATE ' . $tableRef . ' SET ' . implode(', ', $displaySets) . ($where['display'] !== '' ? ' WHERE ' . $where['display'] : '');
            } else {
                $execution = 'DELETE FROM ' . $tableRef . ($where['sql'] !== '' ? ' WHERE ' . $where['sql'] : '');
                $sql = 'DELETE FROM ' . $tableRef . ($where['display'] !== '' ? ' WHERE ' . $where['display'] : '');
            }

            $params = array_merge($values['params'] ?? [], $where['params']);

            return ['sql' => $sql, 'execution_sql' => $execution, 'params' => $params, 'warnings' => $warnings, 'requires_all' => $requiresAll];
        }

        throw new RuntimeException('Choose Insert, Update or Delete.');
    }

    /**
     * @param array<string, mixed> $spec
     * @return array{affected: int, sql: string}
     */
    public function execute(array $spec): array
    {
        $built = $this->build($spec);
        $statement = $this->pdo->prepare($built['execution_sql']);
        $statement->execute($built['params']);

        return ['affected' => $statement->rowCount(), 'sql' => $built['sql']];
    }

    /**
     * Preview a few rows that match an Update/Delete condition.
     *
     * @param array<string, mixed> $spec
     * @return array{columns: list<string>, rows: list<array<string, mixed>>}|null
     */
    public function sample(array $spec): ?array
    {
        $type = (string) ($spec['type'] ?? '');

        if (!in_array($type, [QueryType::UPDATE, QueryType::DELETE], true)) {
            return null;
        }

        $tableName = trim((string) ($spec['table'] ?? ''));
        $table = $this->schema->table($tableName);

        if ($table === null) {
            return null;
        }

        $params = [];
        $where = $this->where($spec, $table, $params);
        $tableRef = $this->driver->quote($this->schema->name) . '.' . $this->driver->quote($tableName);
        $statement = $this->pdo->prepare('SELECT * FROM ' . $tableRef . ($where['sql'] !== '' ? ' WHERE ' . $where['sql'] : '') . ' LIMIT 5');
        $statement->execute($params);
        $columns = [];

        for ($index = 0; $index < $statement->columnCount(); $index++) {
            $columns[] = (string) $statement->getColumnMeta($index)['name'];
        }

        $rows = [];

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rows[] = $row;
        }

        return ['columns' => $columns, 'rows' => $rows];
    }

    /**
     * @param array<string, mixed> $spec
     */
    public function count(array $spec): ?int
    {
        $type = (string) ($spec['type'] ?? '');

        if (!in_array($type, [QueryType::UPDATE, QueryType::DELETE], true)) {
            return null;
        }

        $tableName = trim((string) ($spec['table'] ?? ''));
        $table = $this->schema->table($tableName);

        if ($table === null) {
            return null;
        }

        $params = [];
        $where = $this->where($spec, $table, $params);
        $tableRef = $this->driver->quote($this->schema->name) . '.' . $this->driver->quote($tableName);
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM ' . $tableRef . ($where['sql'] !== '' ? ' WHERE ' . $where['sql'] : ''));
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    /**
     * @param array<string, mixed> $spec
     * @return array{execution: list<string>, display: list<string>, params: list<mixed>}
     */
    private function values(array $spec, $table, array &$params): array
    {
        $execution = [];
        $display = [];
        $columns = [];
        $values = [];

        foreach ((array) ($spec['values'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }

            $name = (string) ($row['column'] ?? '');
            $column = $table->column($name);

            if ($column === null || $column->generated || in_array($name, $columns, true)) {
                continue;
            }

            $columns[] = $name;
            $isNull = (string) ($row['is_null'] ?? '') === '1';
            $execution[] = '?';

            if ($isNull) {
                $display[] = 'NULL';
                $values[] = null;
            } else {
                $display[] = $this->pdo->quote((string) ($row['value'] ?? ''));
                $values[] = (string) ($row['value'] ?? '');
            }
        }

        $params = array_merge($params, $values);

        return ['columns' => $columns, 'execution' => $execution, 'display' => $display, 'params' => $values];
    }

    /**
     * @param array<string, mixed> $spec
     * @return array{sql: string, display: string, params: list<mixed>}
     */
    private function where(array $spec, $table, array &$params): array
    {
        $conditions = [];
        $display = [];
        $match = ($spec['match'] ?? 'all') === 'any' ? ' OR ' : ' AND ';

        foreach ((array) ($spec['where'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }

            $name = (string) ($row['column'] ?? '');
            $column = $table->column($name);
            $operator = strtoupper(trim((string) ($row['operator'] ?? '=')));

            if ($column === null || !in_array($operator, self::OPERATORS, true)) {
                continue;
            }

            $left = $this->driver->quote($name);

            if ($operator === 'IS NULL' || $operator === 'IS NOT NULL') {
                $conditions[] = $left . ' ' . $operator;
                $display[] = $left . ' ' . $operator;
                continue;
            }

            $value = (string) ($row['value'] ?? '');
            $conditions[] = $left . ' ' . $operator . ' ?';
            $display[] = $left . ' ' . $operator . ' ' . $this->pdo->quote($value);
            $params[] = $value;
        }

        return [
            'sql' => $conditions === [] ? '' : implode($match, $conditions),
            'display' => $display === [] ? '' : implode($match, $display),
            'params' => $params,
        ];
    }
}
