<?php

declare(strict_types=1);

namespace Cobalt\Db\Write;

use Cobalt\Db\Driver\Driver;
use Cobalt\Db\Driver\MySqlDriver;
use Cobalt\Db\Schema\Table;
use Cobalt\Db\WriteFailed;
use PDO;
use PDOException;

/**
 * Inserts, updates and deletes one row, addressed by its primary key. Identifiers come from
 * the model; values are always bound.
 */
final class RowEditor
{
    private readonly Driver $driver;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Table $table,
        ?Driver $driver = null,
    ) {
        $this->driver = $driver ?? new MySqlDriver();
    }

    /**
     * @param array<string, string|int|float|null> $key
     * @return array<string, mixed>|null
     */
    public function find(array $key): ?array
    {
        [$where, $params] = $this->keyWhere($key);
        $statement = $this->pdo->prepare(
            'SELECT * FROM ' . $this->qualified() . $where . ' LIMIT 1',
        );
        $statement->execute($params);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $values
     */
    public function insert(array $values): void
    {
        if ($values === []) {
            $this->execute('INSERT INTO ' . $this->qualified() . ' () VALUES ()', []);

            return;
        }

        $columns = array_keys($values);
        $quoted = array_map($this->quote(...), $columns);
        $placeholders = array_fill(0, count($columns), '?');

        $this->execute(
            'INSERT INTO ' . $this->qualified()
            . ' (' . implode(', ', $quoted) . ')'
            . ' VALUES (' . implode(', ', $placeholders) . ')',
            array_values($values),
        );
    }

    /**
     * @param array<string, string|int|float|null> $key
     * @param array<string, mixed> $values
     */
    public function update(array $key, array $values): void
    {
        if ($values === []) {
            return;
        }

        $set = [];

        foreach (array_keys($values) as $column) {
            $set[] = $this->quote($column) . ' = ?';
        }

        [$where, $whereParams] = $this->keyWhere($key);

        $this->execute(
            'UPDATE ' . $this->qualified() . ' SET ' . implode(', ', $set) . $where,
            [...array_values($values), ...$whereParams],
        );
    }

    /**
     * Update one column, optionally restoring its DEFAULT.
     *
     * @param array<string, string|int|float|null> $key
     */
    public function updateCell(array $key, string $column, string|int|float|null $value, bool $useDefault = false): void
    {
        if ($this->table->column($column) === null) {
            throw new \InvalidArgumentException('Unknown column');
        }

        [$where, $whereParams] = $this->keyWhere($key);
        $assignment = $this->quote($column) . ($useDefault ? ' = DEFAULT' : ' = ?');
        $params = $useDefault ? [...$whereParams] : [$value, ...$whereParams];

        $this->execute(
            'UPDATE ' . $this->qualified() . ' SET ' . $assignment . $where,
            $params,
        );
    }

    /**
     * Insert a copy of a row, leaving auto-increment and generated columns to the database.
     *
     * @param array<string, string|int|float|null> $key
     */
    public function duplicate(array $key): void
    {
        $row = $this->find($key);

        if ($row === null) {
            throw new \RuntimeException('Row not found');
        }

        $values = [];

        foreach ($this->table->columns as $column) {
            if ($column->autoIncrement || $column->generated) {
                continue;
            }

            $values[$column->name] = $row[$column->name] ?? null;
        }

        $this->insert($values);
    }

    /**
     * @param array<string, string|int|float|null> $key
     */
    public function delete(array $key): void
    {
        [$where, $params] = $this->keyWhere($key);

        $this->execute('DELETE FROM ' . $this->qualified() . $where, $params);
    }

    /**
     * @param list<mixed> $params
     */
    private function execute(string $sql, array $params): void
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($params);
        } catch (PDOException $error) {
            throw WriteFailed::fromPdo($error);
        }
    }

    /**
     * @param array<string, string|int|float|null> $key
     * @return array{0: string, 1: list<string|int|float|null>}
     */
    private function keyWhere(array $key): array
    {
        $parts = [];

        foreach (array_keys($key) as $column) {
            $parts[] = $this->quote($column) . ' = ?';
        }

        return [' WHERE ' . implode(' AND ', $parts), array_values($key)];
    }

    private function qualified(): string
    {
        return $this->quote($this->table->schema) . '.' . $this->quote($this->table->name);
    }

    private function quote(string $identifier): string
    {
        return $this->driver->quote($identifier);
    }
}
