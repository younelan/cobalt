<?php

declare(strict_types=1);

namespace Cobalt\Db\Browse;

use Cobalt\Db\Schema\ForeignKey;
use Cobalt\Db\Schema\Table;
use Cobalt\Db\ServerConnection;
use PDO;
use RuntimeException;

/**
 * Cross-table operations. MySQL uses native cross-database SQL; PostgreSQL uses a second
 * connection and a target transaction because databases cannot reference each other in SQL.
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
    public function copy(string $source, string $target, array $tables, bool $includeData, bool $includeForeignKeys = true, bool $includeTriggers = true): void
    {
        if ($this->server->driver()->key() === 'pgsql') {
            $this->copyPostgres($source, $target, $tables, $includeData, $includeForeignKeys);
            return;
        }

        $this->copyMysql($source, $target, $tables, $includeData, $includeForeignKeys, $includeTriggers);
    }

    /**
     * @param list<string> $tables
     */
    public function move(string $source, string $target, array $tables): void
    {
        if ($this->server->driver()->key() === 'pgsql') {
            $this->copyPostgres($source, $target, $tables, true, true);
            $quote = $this->server->driver()->quote(...);
            $targets = implode(', ', array_map(
                fn (string $table): string => $quote($this->schema) . '.' . $quote($table),
                $tables,
            ));
            $this->server->pdo()->exec('DROP TABLE ' . $targets . ' CASCADE');
            return;
        }

        $this->assertTargetsFree($target, $tables);
        $quote = $this->server->driver()->quote(...);
        $parts = [];

        foreach ($tables as $table) {
            $parts[] = $quote($source) . '.' . $quote($table) . ' TO ' . $quote($target) . '.' . $quote($table);
        }

        $this->server->pdo()->exec('RENAME TABLE ' . implode(', ', $parts));
    }

    /**
     * @param list<string> $tables
     */
    private function copyMysql(string $source, string $target, array $tables, bool $includeData, bool $includeForeignKeys, bool $includeTriggers): void
    {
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

            if ($includeTriggers) {
                $this->copyMysqlTriggers($source, $target, $tables);
            }

            if ($includeForeignKeys) {
                $ddl = $this->server->ddl();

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
     * @param list<string> $tables
     */
    private function copyPostgres(string $source, string $target, array $tables, bool $includeData, bool $includeForeignKeys): void
    {
        $targetConnection = $this->server->forCatalog($target);
        $targetPdo = $targetConnection->pdo();
        $sourcePdo = $this->server->pdo();
        $sourceSchema = $this->server->schema($source, $this->schema);
        $schemas = $targetConnection->schemas($target);

        if (!in_array($this->schema, $schemas, true)) {
            $quoteSchema = $targetConnection->driver()->quote(...);
            $targetPdo->exec('CREATE SCHEMA ' . $quoteSchema($this->schema));
            $schemas[] = $this->schema;
        }

        $targetSchema = $targetConnection->schema($target, $this->schema);

        foreach ($tables as $table) {
            if ($targetSchema->table($table) !== null) {
                throw new RuntimeException(sprintf('The target already has a table named %s.', $table));
            }
        }

        $quote = $targetConnection->driver()->quote(...);
        $ddl = $targetConnection->ddl();
        $created = [];

        $targetPdo->beginTransaction();

        try {
            foreach ($tables as $table) {
                $sourceTable = $sourceSchema->table($table);

                if ($sourceTable === null) {
                    throw new RuntimeException('Unknown table: ' . $table);
                }

                $copy = new Table(
                    $sourceTable->name,
                    $this->schema,
                    $sourceTable->engine,
                    $sourceTable->rows,
                    $sourceTable->bytes,
                    $sourceTable->comment,
                    $sourceTable->columns,
                    $sourceTable->indexes,
                    [],
                );
                $this->execStatements($targetPdo, $ddl->createTable($copy)->sql);
                $created[] = $table;
            }

            if ($includeData) {
                foreach ($tables as $table) {
                    $this->copyPostgresRows($sourcePdo, $targetPdo, $sourceSchema->table($table), $table);
                }
            }

            if ($includeForeignKeys) {
                foreach ($tables as $table) {
                    $sourceTable = $sourceSchema->table($table);

                    if ($sourceTable === null) {
                        continue;
                    }

                    foreach ($sourceTable->foreignKeys as $foreignKey) {
                        $referencesSelected = in_array($foreignKey->referencedTable, $tables, true);
                        $referencesExisting = $targetConnection->schema($target, $this->schema)->table($foreignKey->referencedTable) !== null;

                        if (!$referencesSelected && !$referencesExisting) {
                            continue;
                        }

                        $copy = new ForeignKey(
                            $foreignKey->name,
                            $foreignKey->columns,
                            $this->schema,
                            $foreignKey->referencedTable,
                            $foreignKey->referencedColumns,
                            $foreignKey->onDelete,
                            $foreignKey->onUpdate,
                        );
                        $targetPdo->exec($ddl->addForeignKey($table, $copy, $this->schema)->sql);
                    }
                }
            }

            $targetPdo->commit();
        } catch (\Throwable $error) {
            if ($targetPdo->inTransaction()) {
                $targetPdo->rollBack();
            }

            throw $error;
        }
    }

    private function copyPostgresRows(PDO $sourcePdo, PDO $targetPdo, ?Table $table, string $name): void
    {
        if ($table === null) {
            return;
        }

        $columns = array_values(array_filter($table->columns, static fn ($column): bool => !$column->generated));

        if ($columns === []) {
            return;
        }

        $quote = $this->server->driver()->quote(...);
        $qualified = $quote($this->schema) . '.' . $quote($name);
        $columnSql = implode(', ', array_map(static fn ($column): string => $quote($column->name), $columns));
        $source = $sourcePdo->query('SELECT ' . $columnSql . ' FROM ' . $qualified);
        $insert = $targetPdo->prepare(
            'INSERT INTO ' . $qualified . ' (' . $columnSql . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')',
        );

        while (($row = $source->fetch(PDO::FETCH_ASSOC)) !== false) {
            $insert->execute(array_values($row));
        }

        foreach ($table->columns as $column) {
            if (!$column->autoIncrement) {
                continue;
            }

            $lookup = $targetPdo->quote($this->schema . '.' . $name);
            $columnLookup = $targetPdo->quote($column->name);
            $targetPdo->exec(
                'SELECT setval(pg_get_serial_sequence(' . $lookup . ', ' . $columnLookup . '), COALESCE(MAX('
                . $quote($column->name) . '), 1)) FROM ' . $qualified,
            );
        }
    }

    private function execStatements(PDO $pdo, string $sql): void
    {
        foreach (preg_split('/;\s*\n\s*\n/', $sql) ?: [$sql] as $statement) {
            $statement = trim($statement);

            if ($statement !== '') {
                $pdo->exec($statement);
            }
        }
    }

    /**
     * CREATE TABLE LIKE does not copy triggers. The definitions from SHOW CREATE TRIGGER are
     * unqualified, so switching to the target database recreates them on the copied tables.
     *
     * @param list<string> $tables
     */
    private function copyMysqlTriggers(string $source, string $target, array $tables): void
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
