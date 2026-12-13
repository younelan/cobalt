<?php

declare(strict_types=1);

namespace Cobalt\Db\Browse;

use Cobalt\Db\Driver\Driver;
use Cobalt\Db\Driver\MySqlDriver;
use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\Table;
use PDO;

/**
 * Reads rows for the grid. Identifiers come from the introspected model, never from the
 * request, so quoting is the only thing that has to be right here.
 */
final class TableBrowser
{
    private const TRUNCATED_FAMILIES = ['text', 'json', 'binary', 'enum', 'set', 'other'];

    private readonly Driver $driver;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Table $table,
        ?Driver $driver = null,
        private readonly CellFormatter $formatter = new CellFormatter(),
    ) {
        $this->driver = $driver ?? new MySqlDriver();
    }

    public function count(?string $filterColumn, string $filter, bool $exact): int
    {
        [$where, $params] = $this->where($filterColumn, $filter, $exact);

        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM ' . $this->qualifiedTable() . $where,
        );
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    /**
     * @return list<array{cells: list<array{text: string, class: string, title: string}>, raw: array<string, mixed>}>
     */
    public function rows(
        int $limit,
        int $offset,
        ?string $sortColumn,
        string $direction,
        ?string $filterColumn,
        string $filter,
        bool $exact,
    ): array {
        [$where, $params] = $this->where($filterColumn, $filter, $exact);

        $sql = 'SELECT ' . $this->selectList()
            . ' FROM ' . $this->qualifiedTable()
            . $where
            . ' ORDER BY ' . $this->orderBy($sortColumn, $direction)
            . ' LIMIT ? OFFSET ?';

        $statement = $this->pdo->prepare($sql);
        $index = 1;

        foreach ($params as $param) {
            $statement->bindValue($index++, $param);
        }

        $statement->bindValue($index++, $limit, PDO::PARAM_INT);
        $statement->bindValue($index, $offset, PDO::PARAM_INT);
        $statement->execute();

        $rows = [];

        foreach ($statement->fetchAll() as $row) {
            $cells = [];

            foreach ($this->table->columns as $column) {
                $cells[] = $this->formatter->format($column, $row[$column->name] ?? null);
            }

            $rows[] = ['cells' => $cells, 'raw' => $row];
        }

        return $rows;
    }

    public function column(string $name): ?Column
    {
        return $this->table->column($name);
    }

    public function quote(string $identifier): string
    {
        return $this->driver->quote($identifier);
    }

    /**
     * Deterministic order: the requested column when valid, otherwise the primary key, with the
     * primary key appended as a tiebreaker so paging cannot repeat or skip rows.
     */
    private function orderBy(?string $sortColumn, string $direction): string
    {
        $parts = [];
        $sorted = $sortColumn !== null ? $this->table->column($sortColumn) : null;
        $direction = strtolower($direction) === 'desc' ? 'DESC' : 'ASC';

        if ($sorted !== null) {
            $parts[] = $this->quote($sorted->name) . ' ' . $direction;
        }

        foreach ($this->table->primaryKeyColumns() as $column) {
            if ($sorted !== null && $column->name === $sorted->name) {
                continue;
            }

            $parts[] = $this->quote($column->name) . ' ' . ($sorted === null ? $direction : 'ASC');
        }

        if ($parts === []) {
            $first = $this->table->columns[0] ?? null;
            $parts[] = $first !== null ? $this->quote($first->name) . ' ' . $direction : '1';
        }

        return implode(', ', $parts);
    }

    private function selectList(): string
    {
        $select = [];

        foreach ($this->table->columns as $column) {
            $quoted = $this->quote($column->name);
            $select[] = in_array($column->family, self::TRUNCATED_FAMILIES, true)
                ? 'LEFT(' . $quoted . ', 500) AS ' . $quoted
                : $quoted;
        }

        return implode(', ', $select);
    }

    private function qualifiedTable(): string
    {
        return $this->quote($this->table->schema) . '.' . $this->quote($this->table->name);
    }

    /**
     * @return array{0: string, 1: list<string>}
     */
    private function where(?string $filterColumn, string $filter, bool $exact): array
    {
        if ($filterColumn === null || $filter === '' || $this->table->column($filterColumn) === null) {
            return ['', []];
        }

        $column = $this->quote($filterColumn);

        if ($exact) {
            return [' WHERE ' . $column . ' = ?', [$filter]];
        }

        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filter);

        return [' WHERE ' . $column . " LIKE ? ESCAPE '!'", ['%' . $escaped . '%']];
    }
}
