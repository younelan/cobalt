<?php

declare(strict_types=1);

namespace Cobalt\Db\Browse;

use Cobalt\Db\Schema\ForeignKey;
use Cobalt\Db\ServerConnection;
use PDO;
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
        $pdo = $this->server->pdo();
        $sourceSchema = $this->server->schema($source);
        $targetSchema = $this->server->schema($target);

        try {
            foreach ($tables as $table) {
                $from = $quote($source) . '.' . $quote($table);
                $to = $quote($target) . '.' . $quote($table);
                $pdo->exec('CREATE TABLE ' . $to . ' LIKE ' . $from);
                $created[] = $table;
            }

            if ($includeData) {
                $pdo->beginTransaction();

                try {
                    foreach ($tables as $table) {
                        $from = $quote($source) . '.' . $quote($table);
                        $to = $quote($target) . '.' . $quote($table);
                        $pdo->exec('INSERT INTO ' . $to . ' SELECT * FROM ' . $from);
                    }

                    $pdo->commit();
                } catch (\Throwable $error) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    throw $error;
                }
            }

            // CREATE TABLE LIKE copies columns/indexes but not foreign keys. Add constraints
            // that can resolve inside the target; references to missing tables are skipped.
            $ddl = $this->server->ddl();

            $this->copyTriggers($source, $target, $tables);

            foreach ($tables as $table) {
                $sourceTable = $sourceSchema->table($table);

                if ($sourceTable === null) {
                    continue;
                }

                foreach ($sourceTable->foreignKeys as $foreignKey) {
                    $referencesSelected = in_array($foreignKey->referencedTable, $tables, true);
                    $referencesExisting = $targetSchema->table($foreignKey->referencedTable) !== null;

                    if (!$referencesSelected && !$referencesExisting) {
                        continue;
                    }

                    $copy = new ForeignKey(
                        $foreignKey->name,
                        $foreignKey->columns,
                        $target,
                        $foreignKey->referencedTable,
                        $foreignKey->referencedColumns,
                        $foreignKey->onDelete,
                        $foreignKey->onUpdate,
                    );
                    $pdo->exec($ddl->addForeignKey($table, $copy, $target)->sql);
                }
            }
        } catch (\Throwable $error) {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');

            foreach (array_reverse($created) as $table) {
                $pdo->exec('DROP TABLE IF EXISTS ' . $quote($target) . '.' . $quote($table));
            }

            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            throw $error;
        }
    }

    /**
     * CREATE TABLE LIKE does not copy triggers. The definitions from SHOW CREATE TRIGGER are
     * unqualified, so switching to the target database recreates them on the copied tables.
     *
     * @param list<string> $tables
     */
    private function copyTriggers(string $source, string $target, array $tables): void
    {
        $pdo = $this->server->pdo();
        $quote = $this->server->driver()->quote(...);
        $statement = $pdo->prepare(
            'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS
             WHERE TRIGGER_SCHEMA = ? AND EVENT_OBJECT_TABLE = ? ORDER BY TRIGGER_NAME',
        );

        $definitions = [];

        foreach ($tables as $table) {
            $statement->execute([$source, $table]);

            foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $trigger) {
                $row = $pdo->query('SHOW CREATE TRIGGER ' . $quote($source) . '.' . $quote((string) $trigger))->fetch(PDO::FETCH_ASSOC);

                foreach ((array) $row as $key => $value) {
                    if (stripos((string) $key, 'create') !== false || stripos((string) $key, 'original statement') !== false) {
                        $definitions[] = (string) $value;
                        break;
                    }
                }
            }
        }

        if ($definitions === []) {
            return;
        }

        $pdo->exec('USE ' . $quote($target));

        foreach ($definitions as $definition) {
            $pdo->exec($definition);
        }

        $pdo->exec('USE ' . $quote($source));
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
