<?php

declare(strict_types=1);

namespace Cobalt\Db\Browse;

use Cobalt\Db\ServerConnection;
use RuntimeException;

/**
 * Cross-table operations for the table list. Copy/move are MySQL-only today because PostgreSQL
 * cannot reference another database in one SQL statement; drop/empty work on both engines.
 */
final class BulkTableAdmin
{
    public function __construct(
        private readonly ServerConnection $server,
        private readonly string $schema,
    ) {
    }

    /**
     * @param list<string> $tables
     */
    public function empty(string $catalog, array $tables): void
    {
        $this->server->pdo()->exec('TRUNCATE TABLE ' . $this->refs($catalog, $tables));
    }

    /**
     * @param list<string> $tables
     */
    public function drop(string $catalog, array $tables): void
    {
        $this->server->pdo()->exec('DROP TABLE IF EXISTS ' . $this->refs($catalog, $tables));
    }

    /**
     * @param list<string> $tables
     */
    public function copy(string $source, string $target, array $tables, bool $includeData): void
    {
        $this->assertMySql();

        $this->assertTargetsFree($target, $tables);
        $quote = $this->server->driver()->quote(...);
        $created = [];

        try {
            foreach ($tables as $table) {
                $from = $quote($source) . '.' . $quote($table);
                $to = $quote($target) . '.' . $quote($table);
                $this->server->pdo()->exec('CREATE TABLE ' . $to . ' LIKE ' . $from);
                $created[] = $table;

                if ($includeData) {
                    $this->server->pdo()->exec('INSERT INTO ' . $to . ' SELECT * FROM ' . $from);
                }
            }
        } catch (\Throwable $error) {
            foreach ($created as $table) {
                $this->server->pdo()->exec('DROP TABLE IF EXISTS ' . $quote($target) . '.' . $quote($table));
            }

            throw $error;
        }
    }

    /**
     * @param list<string> $tables
     */
    public function move(string $source, string $target, array $tables): void
    {
        $this->assertMySql();

        $this->assertTargetsFree($target, $tables);
        $quote = $this->server->driver()->quote(...);
        $parts = [];

        foreach ($tables as $table) {
            $parts[] = $quote($source) . '.' . $quote($table) . ' TO ' . $quote($target) . '.' . $quote($table);
        }

        $this->server->pdo()->exec('RENAME TABLE ' . implode(', ', $parts));
    }

    private function assertMySql(): void
    {
        if ($this->server->driver()->key() !== 'mysql') {
            throw new RuntimeException('Cross-database copy and move are not supported on PostgreSQL yet.');
        }
    }

    /**
     * @param list<string> $tables
     */
    private function assertTargetsFree(string $target, array $tables): void
    {
        $schema = $this->server->schema($target);

        foreach ($tables as $table) {
            if ($schema->table($table) !== null) {
                throw new RuntimeException(sprintf('The target already has a table named %s.', $table));
            }
        }
    }

    /**
     * @param list<string> $tables
     */
    private function refs(string $catalog, array $tables): string
    {
        $quote = $this->server->driver()->quote(...);

        return implode(', ', array_map(
            fn (string $table): string => $quote($this->schema) . '.' . $quote($table),
            $tables,
        ));
    }
}
