<?php

declare(strict_types=1);

namespace Cobalt\Db;

use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\ForeignKey;
use Cobalt\Db\Schema\Index;
use Cobalt\Db\Schema\IndexPart;
use Cobalt\Db\Schema\Schema;
use Cobalt\Db\Schema\Table;
use Cobalt\Db\Driver\Introspector;
use PDO;

/**
 * Reads a MySQL schema into the model. Four bulk queries per database, not one per table,
 * and it keeps the raw type and vendor details the UI has to show.
 */
final class MySqlIntrospector implements Introspector
{
    /** @var array<string, Schema> */
    private array $memo = [];

    public function __construct(
        private readonly PDO $pdo,
        private readonly TypeClassifier $types = new TypeClassifier(),
    ) {
    }

    /**
     * @return list<string>
     */
    public function catalogs(): array
    {
        $names = $this->pdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN);

        return array_values(array_map(static fn (mixed $name): string => (string) $name, $names));
    }

    /**
     * @return list<array{name: string, tables: int, bytes: int}>
     */
    public function databases(): array
    {
        $stats = $this->databaseStats();
        $databases = [];

        foreach ($this->catalogs() as $name) {
            $databases[] = [
                'name' => $name,
                'tables' => (int) ($stats[$name]['tables'] ?? 0),
                'bytes' => (int) ($stats[$name]['bytes'] ?? 0),
            ];
        }

        return $databases;
    }

    public function schemas(string $catalog): array
    {
        return [];
    }

    public function schema(string $catalog, ?string $schema = null): Schema
    {
        if (isset($this->memo[$catalog])) {
            return $this->memo[$catalog];
        }

        $columns = $this->columnsByTable($catalog);
        $indexes = $this->indexesByTable($catalog);
        $foreignKeys = $this->foreignKeysByTable($catalog);
        $tables = [];

        foreach ($this->tableRows($catalog) as $row) {
            $name = (string) $row['TABLE_NAME'];

            $tables[] = new Table(
                name: $name,
                schema: $catalog,
                engine: (string) ($row['ENGINE'] ?? ''),
                rows: (int) ($row['TABLE_ROWS'] ?? 0),
                bytes: (int) ($row['DATA_LENGTH'] ?? 0) + (int) ($row['INDEX_LENGTH'] ?? 0),
                comment: (string) ($row['TABLE_COMMENT'] ?? ''),
                columns: $columns[$name] ?? [],
                indexes: $indexes[$name] ?? [],
                foreignKeys: $foreignKeys[$name] ?? [],
            );
        }

        return $this->memo[$catalog] = new Schema($catalog, $catalog, $tables);
    }

    public function table(string $catalog, string $table): ?Table
    {
        return $this->schema($catalog)->table($table);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function tableRows(string $catalog): array
    {
        $sql = <<<'SQL'
            SELECT TABLE_NAME, ENGINE, TABLE_ROWS, DATA_LENGTH, INDEX_LENGTH, TABLE_COMMENT
            FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'
            ORDER BY TABLE_NAME
            SQL;

        $statement = $this->pdo->prepare($sql);
        $statement->execute([$catalog]);

        return $statement->fetchAll();
    }

    /**
     * @return array<string, list<Column>>
     */
    private function columnsByTable(string $catalog): array
    {
        $sql = <<<'SQL'
            SELECT TABLE_NAME, COLUMN_NAME, ORDINAL_POSITION, COLUMN_TYPE, DATA_TYPE,
                   IS_NULLABLE, COLUMN_DEFAULT, EXTRA, COLUMN_COMMENT, COLLATION_NAME
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = ?
            ORDER BY TABLE_NAME, ORDINAL_POSITION
            SQL;

        $statement = $this->pdo->prepare($sql);
        $statement->execute([$catalog]);

        $columns = [];

        foreach ($statement->fetchAll() as $row) {
            $extra = strtolower((string) ($row['EXTRA'] ?? ''));
            $rawType = (string) $row['COLUMN_TYPE'];
            $default = $row['COLUMN_DEFAULT'];

            $columns[(string) $row['TABLE_NAME']][] = new Column(
                name: (string) $row['COLUMN_NAME'],
                position: (int) $row['ORDINAL_POSITION'],
                rawType: $rawType,
                family: $this->types->family($rawType, (string) $row['DATA_TYPE']),
                nullable: strtoupper((string) $row['IS_NULLABLE']) === 'YES',
                default: $default === null ? null : (string) $default,
                autoIncrement: str_contains($extra, 'auto_increment'),
                generated: str_contains($extra, 'virtual generated') || str_contains($extra, 'stored generated'),
                comment: (string) ($row['COLUMN_COMMENT'] ?? ''),
                collation: $row['COLLATION_NAME'] === null ? null : (string) $row['COLLATION_NAME'],
            );
        }

        return $columns;
    }

    /**
     * @return array<string, list<Index>>
     */
    private function indexesByTable(string $catalog): array
    {
        $sql = <<<'SQL'
            SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME,
                   SUB_PART, INDEX_TYPE, EXPRESSION
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = ?
            ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX
            SQL;

        $statement = $this->pdo->prepare($sql);
        $statement->execute([$catalog]);

        /** @var array<string, array<string, array{unique: bool, type: string, parts: list<IndexPart>}>> $grouped */
        $grouped = [];

        foreach ($statement->fetchAll() as $row) {
            $table = (string) $row['TABLE_NAME'];
            $name = (string) $row['INDEX_NAME'];

            $grouped[$table][$name] ??= [
                'unique' => (int) $row['NON_UNIQUE'] === 0,
                'type' => (string) $row['INDEX_TYPE'],
                'parts' => [],
            ];

            $grouped[$table][$name]['parts'][] = new IndexPart(
                column: (string) ($row['COLUMN_NAME'] ?? ''),
                subPart: $row['SUB_PART'] === null ? null : (int) $row['SUB_PART'],
                expression: $row['EXPRESSION'] === null ? null : (string) $row['EXPRESSION'],
            );
        }

        $indexes = [];

        foreach ($grouped as $table => $definitions) {
            foreach ($definitions as $name => $definition) {
                $indexes[$table][] = new Index(
                    name: $name,
                    unique: $definition['unique'],
                    type: $definition['type'],
                    parts: $definition['parts'],
                );
            }
        }

        return $indexes;
    }

    /**
     * @return array<string, list<ForeignKey>>
     */
    private function foreignKeysByTable(string $catalog): array
    {
        $sql = <<<'SQL'
            SELECT k.TABLE_NAME, k.CONSTRAINT_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_SCHEMA,
                   k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, k.ORDINAL_POSITION,
                   r.DELETE_RULE, r.UPDATE_RULE
            FROM information_schema.KEY_COLUMN_USAGE k
            JOIN information_schema.REFERENTIAL_CONSTRAINTS r
              ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
             AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
             AND r.TABLE_NAME = k.TABLE_NAME
            WHERE k.TABLE_SCHEMA = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL
            ORDER BY k.TABLE_NAME, k.CONSTRAINT_NAME, k.ORDINAL_POSITION
            SQL;

        $statement = $this->pdo->prepare($sql);
        $statement->execute([$catalog]);

        /** @var array<string, array<string, array{columns: list<string>, refSchema: string, refTable: string, refColumns: list<string>, onDelete: string, onUpdate: string}>> $grouped */
        $grouped = [];

        foreach ($statement->fetchAll() as $row) {
            $table = (string) $row['TABLE_NAME'];
            $name = (string) $row['CONSTRAINT_NAME'];

            $grouped[$table][$name] ??= [
                'columns' => [],
                'refSchema' => (string) $row['REFERENCED_TABLE_SCHEMA'],
                'refTable' => (string) $row['REFERENCED_TABLE_NAME'],
                'refColumns' => [],
                'onDelete' => (string) $row['DELETE_RULE'],
                'onUpdate' => (string) $row['UPDATE_RULE'],
            ];

            $grouped[$table][$name]['columns'][] = (string) $row['COLUMN_NAME'];
            $grouped[$table][$name]['refColumns'][] = (string) $row['REFERENCED_COLUMN_NAME'];
        }

        $foreignKeys = [];

        foreach ($grouped as $table => $definitions) {
            foreach ($definitions as $name => $definition) {
                $foreignKeys[$table][] = new ForeignKey(
                    name: $name,
                    columns: $definition['columns'],
                    referencedSchema: $definition['refSchema'],
                    referencedTable: $definition['refTable'],
                    referencedColumns: $definition['refColumns'],
                    onDelete: $definition['onDelete'],
                    onUpdate: $definition['onUpdate'],
                );
            }
        }

        return $foreignKeys;
    }

    /**
     * @return array<string, array{tables: int, bytes: int}>
     */
    private function databaseStats(): array
    {
        $sql = <<<'SQL'
            SELECT TABLE_SCHEMA AS db_name,
                   COUNT(*) AS table_count,
                   COALESCE(SUM(DATA_LENGTH + INDEX_LENGTH), 0) AS bytes
            FROM information_schema.TABLES
            WHERE TABLE_TYPE IN ('BASE TABLE', 'VIEW')
            GROUP BY TABLE_SCHEMA
            SQL;

        try {
            $stats = [];

            foreach ($this->pdo->query($sql)->fetchAll() as $row) {
                $stats[(string) $row['db_name']] = [
                    'tables' => (int) $row['table_count'],
                    'bytes' => (int) $row['bytes'],
                ];
            }

            return $stats;
        } catch (\PDOException) {
            return [];
        }
    }
}
