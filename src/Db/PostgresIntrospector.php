<?php

declare(strict_types=1);

namespace Cobalt\Db;

use Cobalt\Db\Driver\Introspector;
use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\ForeignKey;
use Cobalt\Db\Schema\Index;
use Cobalt\Db\Schema\IndexPart;
use Cobalt\Db\Schema\Schema;
use Cobalt\Db\Schema\Table;
use PDO;

/**
 * PostgreSQL introspection for the connected database. v1 covers the public schema; additional
 * schemas are a later step, and the model already has a place for them.
 */
final class PostgresIntrospector implements Introspector
{
    private const DEFAULT_SCHEMA = 'public';

    /** @var array<string, Schema> */
    private array $memo = [];

    public function __construct(
        private readonly PDO $pdo,
        private readonly TypeClassifier $types = new TypeClassifier(),
    ) {
    }

    public function catalogs(): array
    {
        $statement = $this->pdo->query(
            "SELECT datname FROM pg_database
             WHERE datallowconn AND NOT datistemplate
             ORDER BY datname",
        );

        return array_values(array_map(
            static fn (array $row): string => (string) $row['datname'],
            $statement->fetchAll(),
        ));
    }

    public function databases(): array
    {
        $stats = $this->pdo->query(
            "SELECT COUNT(*) AS tables,
                    COALESCE(SUM(pg_total_relation_size(c.oid)), 0) AS bytes
             FROM pg_class c
             JOIN pg_namespace n ON n.oid = c.relnamespace
             WHERE c.relkind = 'r'
               AND n.nspname NOT LIKE 'pg\\_%' AND n.nspname <> 'information_schema'",
        )->fetch();

        $databases = [];

        foreach ($this->pdo->query(
            'SELECT datname, pg_database_size(datname) AS bytes FROM pg_database
             WHERE datallowconn AND NOT datistemplate ORDER BY datname',
        )->fetchAll() as $row) {
            $databases[] = [
                'name' => (string) $row['datname'],
                'tables' => 0,
                'bytes' => (int) $row['bytes'],
            ];
        }

        // Only the connected database can report table counts without reconnecting.
        $current = (string) $this->pdo->query('SELECT current_database()')->fetchColumn();

        foreach ($databases as $index => $database) {
            if ($database['name'] === $current) {
                $databases[$index]['tables'] = (int) ($stats['tables'] ?? 0);
                $databases[$index]['bytes'] = (int) ($stats['bytes'] ?? 0);
            }
        }

        return $databases;
    }

    /**
     * @return list<string>
     */
    public function schemas(string $catalog): array
    {
        $current = (string) ($this->pdo->query('SELECT current_database()')->fetchColumn());

        if ($catalog !== $current) {
            return [];
        }

        $statement = $this->pdo->query(
            "SELECT nspname FROM pg_namespace
             WHERE nspname NOT LIKE 'pg\\_%' AND nspname <> 'information_schema'
             ORDER BY nspname",
        );

        return array_values(array_map(
            static fn (array $row): string => (string) $row['nspname'],
            $statement->fetchAll(),
        ));
    }

    public function schema(string $catalog, ?string $schema = null): Schema
    {
        $schema ??= self::DEFAULT_SCHEMA;
        $key = $catalog . "\0" . $schema;

        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }

        $current = (string) ($this->pdo->query('SELECT current_database()')->fetchColumn());

        if ($catalog !== $current) {
            return $this->memo[$key] = new Schema($catalog, $schema, []);
        }

        $columns = $this->columnsByTable($schema);
        $indexes = $this->indexesByTable($schema);
        $foreignKeys = $this->foreignKeysByTable($schema);
        $tables = [];

        foreach ($this->tableRows($schema) as $row) {
            $name = (string) $row['relname'];

            $tables[] = new Table(
                name: $name,
                schema: $schema,
                engine: 'PostgreSQL',
                rows: (int) $row['row_estimate'],
                bytes: (int) $row['bytes'],
                comment: (string) ($row['comment'] ?? ''),
                columns: $columns[$name] ?? [],
                indexes: $indexes[$name] ?? [],
                foreignKeys: $foreignKeys[$name] ?? [],
            );
        }

        return $this->memo[$key] = new Schema($catalog, $schema, $tables);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function tableRows(string $schema): array
    {
        $statement = $this->pdo->prepare(<<<'SQL'
            SELECT c.relname,
                   COALESCE(c.reltuples, 0)::bigint AS row_estimate,
                   pg_total_relation_size(c.oid) AS bytes,
                   COALESCE(obj_description(c.oid, 'pg_class'), '') AS comment
            FROM pg_class c
            JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE c.relkind = 'r' AND n.nspname = ?
            ORDER BY c.relname
            SQL);
        $statement->execute([$schema]);

        return $statement->fetchAll();
    }

    /**
     * @return array<string, list<Column>>
     */
    private function columnsByTable(string $schema): array
    {
        $statement = $this->pdo->prepare(<<<'SQL'
            SELECT table_name, column_name, ordinal_position, data_type, udt_name,
                   character_maximum_length, numeric_precision, numeric_scale,
                   is_nullable, column_default, is_identity, is_generated, collation_name
            FROM information_schema.columns
            WHERE table_schema = ?
            ORDER BY table_name, ordinal_position
            SQL);
        $statement->execute([$schema]);

        $comments = [];
        $commentStatement = $this->pdo->prepare(
            "SELECT c.relname AS table_name, a.attname AS column_name, col_description(c.oid, a.attnum) AS comment
             FROM pg_attribute a
             JOIN pg_class c ON c.oid = a.attrelid
             JOIN pg_namespace n ON n.oid = c.relnamespace
             WHERE n.nspname = ? AND a.attnum > 0 AND NOT a.attisdropped",
        );
        $commentStatement->execute([$schema]);

        foreach ($commentStatement->fetchAll() as $row) {
            $comments[(string) $row['table_name']][(string) $row['column_name']] = (string) ($row['comment'] ?? '');
        }

        $columns = [];

        foreach ($statement->fetchAll() as $row) {
            $rawType = $this->rawType($row);
            $default = $row['column_default'];

            $columns[(string) $row['table_name']][] = new Column(
                name: (string) $row['column_name'],
                position: (int) $row['ordinal_position'],
                rawType: $rawType,
                family: $this->types->family($rawType, (string) $row['data_type']),
                nullable: strtoupper((string) $row['is_nullable']) === 'YES',
                default: $default === null ? null : (string) $default,
                autoIncrement: strtoupper((string) $row['is_identity']) === 'YES',
                generated: strtoupper((string) $row['is_generated']) === 'ALWAYS',
                comment: $comments[(string) $row['table_name']][(string) $row['column_name']] ?? '',
                collation: $row['collation_name'] === null ? null : (string) $row['collation_name'],
            );
        }

        return $columns;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function rawType(array $row): string
    {
        $type = strtolower((string) $row['data_type']);
        $length = $row['character_maximum_length'];

        if (in_array($type, ['character varying', 'character'], true) && $length !== null) {
            return $type . '(' . (int) $length . ')';
        }

        if ($type === 'numeric' && $row['numeric_precision'] !== null) {
            return 'numeric(' . (int) $row['numeric_precision'] . ',' . (int) ($row['numeric_scale'] ?? 0) . ')';
        }

        if ($type === 'user-defined' || $type === 'array') {
            return (string) $row['udt_name'];
        }

        return (string) $row['data_type'];
    }

    /**
     * @return array<string, list<Index>>
     */
    private function indexesByTable(string $schema): array
    {
        $statement = $this->pdo->prepare(<<<'SQL'
            SELECT t.relname AS table_name, i.relname AS index_name,
                   ix.indisunique AS is_unique, ix.indisprimary AS is_primary,
                   am.amname AS index_type, a.attname AS column_name
            FROM pg_index ix
            JOIN pg_class t ON t.oid = ix.indrelid
            JOIN pg_class i ON i.oid = ix.indexrelid
            JOIN pg_namespace n ON n.oid = t.relnamespace
            JOIN pg_am am ON am.oid = i.relam
            CROSS JOIN LATERAL unnest(ix.indkey) WITH ORDINALITY AS k(attnum, ord)
            LEFT JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = k.attnum
            WHERE n.nspname = ?
            ORDER BY t.relname, i.relname, k.ord
            SQL);
        $statement->execute([$schema]);

        /** @var array<string, array<string, array{unique: bool, type: string, parts: list<IndexPart>}>> $grouped */
        $grouped = [];

        foreach ($statement->fetchAll() as $row) {
            $table = (string) $row['table_name'];
            $name = (string) $row['index_name'];
            $isPrimary = (bool) $row['is_primary'];

            if ($isPrimary) {
                $name = 'PRIMARY';
            }

            $grouped[$table][$name] ??= [
                'unique' => (bool) $row['is_unique'],
                'type' => strtoupper((string) $row['index_type']),
                'parts' => [],
            ];

            $grouped[$table][$name]['parts'][] = new IndexPart((string) ($row['column_name'] ?? ''));
        }

        $indexes = [];

        foreach ($grouped as $table => $definitions) {
            foreach ($definitions as $name => $definition) {
                $indexes[$table][] = new Index($name, $definition['unique'], $definition['type'], $definition['parts']);
            }
        }

        return $indexes;
    }

    /**
     * @return array<string, list<ForeignKey>>
     */
    private function foreignKeysByTable(string $schema): array
    {
        $statement = $this->pdo->prepare(<<<'SQL'
            SELECT con.conname, t.relname AS table_name, a.attname AS column_name,
                   rt.relname AS ref_table, n2.nspname AS ref_schema, ra.attname AS ref_column,
                   u.ord, con.confdeltype, con.confupdtype
            FROM pg_constraint con
            JOIN pg_class t ON t.oid = con.conrelid
            JOIN pg_namespace n ON n.oid = t.relnamespace
            JOIN pg_class rt ON rt.oid = con.confrelid
            JOIN pg_namespace n2 ON n2.oid = rt.relnamespace
            CROSS JOIN LATERAL unnest(con.conkey) WITH ORDINALITY AS u(attnum, ord)
            JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = u.attnum
            JOIN LATERAL unnest(con.confkey) WITH ORDINALITY AS ru(attnum, ord) ON ru.ord = u.ord
            JOIN pg_attribute ra ON ra.attrelid = rt.oid AND ra.attnum = ru.attnum
            WHERE con.contype = 'f' AND n.nspname = ?
            ORDER BY t.relname, con.conname, u.ord
            SQL);
        $statement->execute([$schema]);

        /** @var array<string, array<string, array{columns: list<string>, refSchema: string, refTable: string, refColumns: list<string>, onDelete: string, onUpdate: string}>> $grouped */
        $grouped = [];

        foreach ($statement->fetchAll() as $row) {
            $table = (string) $row['table_name'];
            $name = (string) $row['conname'];

            $grouped[$table][$name] ??= [
                'columns' => [],
                'refSchema' => (string) $row['ref_schema'],
                'refTable' => (string) $row['ref_table'],
                'refColumns' => [],
                'onDelete' => $this->rule((string) $row['confdeltype']),
                'onUpdate' => $this->rule((string) $row['confupdtype']),
            ];

            $grouped[$table][$name]['columns'][] = (string) $row['column_name'];
            $grouped[$table][$name]['refColumns'][] = (string) $row['ref_column'];
        }

        $foreignKeys = [];

        foreach ($grouped as $table => $definitions) {
            foreach ($definitions as $name => $definition) {
                $foreignKeys[$table][] = new ForeignKey(
                    $name,
                    $definition['columns'],
                    $definition['refSchema'],
                    $definition['refTable'],
                    $definition['refColumns'],
                    $definition['onDelete'],
                    $definition['onUpdate'],
                );
            }
        }

        return $foreignKeys;
    }

    private function rule(string $code): string
    {
        return match ($code) {
            'c' => 'CASCADE',
            'n' => 'SET NULL',
            'd' => 'SET DEFAULT',
            'r' => 'RESTRICT',
            default => 'NO ACTION',
        };
    }
}
