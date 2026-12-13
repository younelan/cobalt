<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\Ddl\DdlException;
use Cobalt\Db\Driver\Ddl;
use Cobalt\Db\Driver\MySqlDriver;
use Cobalt\Db\Ddl\DdlStatement;
use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\ForeignKey;
use Cobalt\Db\Schema\Index;
use Cobalt\Db\Schema\IndexPart;
use Cobalt\Db\Schema\Table;
use Cobalt\Db\ServerConnection;
use Cobalt\Db\TypeClassifier;
use Cobalt\Http\HttpException;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use PDOException;

/**
 * Schema changes. Nothing executes during preview: the statements live in the session under a
 * one-time token, and apply runs exactly those server-generated statements.
 */
final class DdlController extends Controller
{
    private const SESSION_KEY = 'ddl_pending';
    private const TTL = 600;

    /**
     * @param array<string, string> $params
     */
    public function createForm(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;

        return Response::html($this->view->render('ddl/create.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'types' => $server->driver()->types(),
            'rows' => array_fill(0, 5, null),
            'next_index' => 5,
            'can_comment' => $server->driver()->key() === 'mysql',
            'back_url' => $request->url('/databases/' . rawurlencode($catalog)),
        ]));
    }

    /**
     * @param array<string, string> $params
     */
    public function columnForm(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $name = (string) ($params['column'] ?? '');
        $column = $name !== '' ? $table->column($name) : null;

        if ($name !== '' && $column === null) {
            throw new HttpException(404, 'Unknown column');
        }

        return Response::html($this->view->render('ddl/column.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'table' => $table,
            'column' => $column,
            'types' => $server->driver()->types(),
            'can_comment' => $server->driver()->key() === 'mysql',
            'can_position' => $server->driver()->key() === 'mysql',
            'back_url' => $this->tableUrl($request, $catalog, $table->name) . '/structure',
        ]));
    }

    /**
     * @param array<string, string> $params
     */
    public function columnsForm(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $rows = array_fill(0, 4, null);

        return Response::html($this->view->render('ddl/columns.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'table' => $table,
            'types' => $server->driver()->types(),
            'rows' => $rows,
            'next_index' => count($rows),
            'can_comment' => $server->driver()->key() === 'mysql',
            'can_position' => $server->driver()->key() === 'mysql',
            'back_url' => $this->tableUrl($request, $catalog, $table->name) . '/structure',
        ]));
    }

    /**
     * @param array<string, string> $params
     */
    public function indexForm(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;

        return Response::html($this->view->render('ddl/index.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'table' => $table,
            'selected_columns' => array_values(array_filter(array_map(
                'trim',
                explode(',', (string) ($request->query['columns'] ?? $request->query['column'] ?? '')),
            ))),
            'back_url' => $this->tableUrl($request, $catalog, $table->name) . '/structure',
        ]));
    }

    /**
     * @param array<string, string> $params
     */
    public function foreignKeyForm(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $catalogs = $this->catalogs($server);
        $tables = [];
        $isPg = $server->driver()->key() === 'pgsql';

        foreach ($catalogs as $name) {
            try {
                $schema = $server->schema($name, $isPg ? 'public' : null);

                foreach ($schema->tables as $candidate) {
                    $tables[] = ($isPg ? $schema->name : $name) . '.' . $candidate->name;
                }
            } catch (PDOException) {
                // A database we cannot read should not break the whole list.
            }
        }

        return Response::html($this->view->render('ddl/foreign_key.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'table' => $table,
            'tables' => $tables,
            'back_url' => $this->tableUrl($request, $catalog, $table->name) . '/structure',
        ]));
    }

    public function preview(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $back = (string) ($request->post['back'] ?? '');
        $back = str_starts_with($back, '/') ? $back : $request->url('/databases/' . rawurlencode($catalog));

        $structure = fn (string $table): string => $this->tableUrl($request, $catalog, $table) . '/structure';

        try {
            [$statements, $summary, $target] = $this->build($server, $catalog, (string) ($request->post['op'] ?? ''), $request->post, $structure);
        } catch (DdlException $failed) {
            return Response::html($this->view->render('ddl/preview.html.twig', [
                'server' => $this->serverInfo($server),
                'catalog' => $catalog,
                'summary' => '',
                'statements' => [],
                'error' => $failed->getMessage(),
                'back_url' => $back,
            ]), 422);
        }

        $token = bin2hex(random_bytes(16));
        $this->remember($token, [
            'catalog' => $catalog,
            'summary' => $summary,
            'statements' => array_map(static fn (DdlStatement $statement): array => [
                'sql' => $statement->sql,
                'destructive' => $statement->destructive,
                'warnings' => $statement->warnings,
            ], $statements),
            'back' => $target,
            'time' => time(),
        ]);

        return Response::html($this->view->render('ddl/preview.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'summary' => $summary,
            'statements' => $statements,
            'token' => $token,
            'back_url' => $back,
        ]));
    }

    public function apply(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $token = (string) ($request->post['token'] ?? '');
        $pending = $_SESSION[self::SESSION_KEY][$token] ?? null;

        if (!is_array($pending) || ($pending['catalog'] ?? null) !== $catalog || (time() - (int) $pending['time']) > self::TTL) {
            throw new HttpException(404, 'This change has expired. Build it again.');
        }

        unset($_SESSION[self::SESSION_KEY][$token]);

        $applied = 0;
        $failedSql = null;
        $error = null;
        $errorKey = null;

        foreach ($pending['statements'] as $statement) {
            try {
                $server->pdo()->exec($statement['sql']);
                $applied++;
            } catch (PDOException $exception) {
                $error = $exception->getMessage();
                $errorKey = DatabaseError::key(
                    $server->driver()->key(),
                    (string) $exception->getCode(),
                    isset($exception->errorInfo[1]) ? (string) $exception->errorInfo[1] : null,
                    $error,
                );
                $failedSql = $statement['sql'];
                break;
            }
        }

        $this->cache?->clear();

        if ($error !== null) {
            return Response::html($this->view->render('ddl/preview.html.twig', [
                'server' => $this->serverInfo($server),
                'catalog' => $catalog,
                'summary' => (string) $pending['summary'],
                'statements' => [],
                'error' => $error,
                'error_key' => $errorKey,
                'failed_sql' => $failedSql,
                'applied' => $applied,
                'back_url' => (string) $pending['back'],
            ]), 500);
        }

        $target = (string) $pending['back'];

        return Response::redirect($target . (str_contains($target, '?') ? '&' : '?') . 'msg=changed');
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: list<DdlStatement>, 1: string, 2: string}
     */
    private function build(ServerConnection $server, string $catalog, string $op, array $input, callable $structure): array
    {
        $ddl = $server->ddl();

        return match ($op) {
            'create_table' => $this->createTable($server, $catalog, $input, $structure),
            'add_column' => $this->columnChange($server, $catalog, $input, $ddl, false, $structure),
            'add_columns' => $this->addColumnsBatch($server, $catalog, $input, $ddl, $structure),
            'table_options' => $this->tableOptions($server, $catalog, $input, $ddl, $structure),
            'modify_column' => $this->columnChange($server, $catalog, $input, $ddl, true, $structure),
            'drop_column' => $this->dropColumn($server, $catalog, $input, $ddl, $structure),
            'drop_columns' => $this->dropColumns($server, $catalog, $input, $ddl, $structure),
            'add_index' => $this->addIndex($server, $catalog, $input, $ddl, $structure),
            'drop_index' => $this->dropIndex($server, $catalog, $input, $ddl, $structure),
            'add_foreign_key' => $this->addForeignKey($server, $catalog, $input, $ddl, $structure),
            'drop_foreign_key' => $this->dropForeignKey($server, $catalog, $input, $ddl, $structure),
            'save_object' => $this->saveObject($server, $catalog, $input, $structure),
            'drop_object' => $this->dropObject($server, $catalog, $input, $structure),
            default => throw new DdlException('Unknown operation.'),
        };
    }


    /**
     * Create or replace a view, routine, trigger or event. The definition is the full
     * CREATE statement, edited in the object editor; it is previewed before apply.
     *
     * @param array<string, mixed> $input
     * @return array{0: list<DdlStatement>, 1: string, 2: string}
     */
    private function saveObject(ServerConnection $server, string $catalog, array $input, callable $structure): array
    {
        $type = $this->objectType((string) ($input['type'] ?? ''));
        $name = $this->identifier((string) ($input['name'] ?? ''), 'Object name');
        $definition = trim((string) ($input['definition'] ?? ''));

        if ($definition === '' || preg_match('/^CREATE\b/i', $definition) !== 1) {
            throw new DdlException('The definition must start with CREATE.');
        }

        $existing = (string) ($input['existing'] ?? '') === '1';
        $statements = [];
        $skipDrop = $server->driver()->key() === 'pgsql'
            && in_array($type, ['view', 'routine'], true)
            && preg_match('/^CREATE\s+OR\s+REPLACE\b/i', $definition) === 1;

        if ($existing && !$skipDrop) {
            $statements[] = $this->objectDropStatement($server, $catalog, $type, $name, $input);
        }

        $statements[] = new DdlStatement($definition);

        return [
            $statements,
            sprintf('%s %s %s.', $existing ? 'Replace' : 'Create', $type, $name),
            $this->objectTarget($catalog, $input),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: list<DdlStatement>, 1: string, 2: string}
     */
    private function dropObject(ServerConnection $server, string $catalog, array $input, callable $structure): array
    {
        $type = $this->objectType((string) ($input['type'] ?? ''));
        $name = $this->identifier((string) ($input['name'] ?? ''), 'Object name');

        return [
            [$this->objectDropStatement($server, $catalog, $type, $name, $input)],
            sprintf('Drop %s %s.', $type, $name),
            $this->objectTarget($catalog, $input),
        ];
    }

    private function objectType(string $type): string
    {
        $type = strtolower(trim($type));

        if (!in_array($type, ['view', 'routine', 'trigger', 'event'], true)) {
            throw new DdlException('Unknown object type.');
        }

        return $type;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function objectDropStatement(ServerConnection $server, string $catalog, string $type, string $name, array $input): DdlStatement
    {
        $quote = $server->driver()->quote(...);
        $schema = $this->currentSchema($server, $catalog) ?? $server->driver()->defaultSchema($catalog);
        $qualified = $quote($schema) . '.' . $quote($name);
        $isPg = $server->driver()->key() === 'pgsql';

        $sql = match ($type) {
            'view' => 'DROP VIEW IF EXISTS ' . $qualified,
            'routine' => $isPg
                ? 'DROP ROUTINE IF EXISTS ' . $qualified
                : 'DROP ' . $this->routineType($input) . ' IF EXISTS ' . $qualified,
            'trigger' => $isPg
                ? 'DROP TRIGGER IF EXISTS ' . $quote($name) . ' ON ' . $quote($schema) . '.' . $quote((string) ($input['table'] ?? ''))
                : 'DROP TRIGGER IF EXISTS ' . $qualified,
            'event' => $isPg ? throw new DdlException('PostgreSQL has no events.') : 'DROP EVENT IF EXISTS ' . $qualified,
        };

        if ($type === 'trigger' && $isPg && trim((string) ($input['table'] ?? '')) === '') {
            throw new DdlException('Choose the trigger table.');
        }

        return new DdlStatement($sql, true);
    }

    /**
     * @param array<string, mixed> $input
     */
    private function routineType(array $input): string
    {
        $type = strtoupper((string) ($input['routine_type'] ?? 'PROCEDURE'));

        if (!in_array($type, ['PROCEDURE', 'FUNCTION'], true)) {
            throw new DdlException('Choose a routine type.');
        }

        return $type;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function objectTarget(string $catalog, array $input): string
    {
        $back = (string) ($input['back'] ?? '');

        return str_starts_with($back, '/') ? $back : '/databases/' . rawurlencode($catalog) . '/objects';
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: list<DdlStatement>, 1: string, 2: string}
     */
    private function createTable(ServerConnection $server, string $catalog, array $input, callable $structure): array
    {
        $ddl = $server->ddl();
        $types = $server->driver()->types();
        $schema = $this->currentSchema($server, $catalog) ?? $server->driver()->defaultSchema($catalog);
        $name = $this->identifier((string) ($input['name'] ?? ''), 'Table name');
        $rows = $input['columns'] ?? [];
        $columns = [];
        $primary = [];
        $position = 1;

        foreach (is_array($rows) ? $rows : [] as $row) {
            if (!is_array($row) || trim((string) ($row['name'] ?? '')) === '') {
                continue;
            }

            $column = $this->columnFromInput($row, $position++, null, $types);
            $columns[] = $column;

            if (($row['primary'] ?? '') !== '') {
                $primary[] = new IndexPart($column->name);
            }
        }

        if ($columns === []) {
            throw new DdlException('A table needs at least one column.');
        }

        foreach ($columns as $column) {
            if ($column->autoIncrement && $primary === []) {
                throw new DdlException('An auto-increment column must be part of the primary key.');
            }
        }

        $indexes = $primary === [] ? [] : [new Index('PRIMARY', true, 'BTREE', $primary)];
        $table = new Table($name, $schema, $server->driver()->defaultEngine(), 0, 0, '', $columns, $indexes, []);

        return [[$ddl->createTable($table)], sprintf('Create table %s with %d columns.', $name, count($columns)), $structure($name)];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: list<DdlStatement>, 1: string, 2: string}
     */
    private function columnChange(ServerConnection $server, string $catalog, array $input, Ddl $ddl, bool $modify, callable $structure): array
    {
        $table = $this->table($server, $catalog, (string) ($input['table'] ?? ''));
        $types = $server->driver()->types();

        if ($modify) {
            $existing = $table->column((string) ($input['column'] ?? ''));

            if ($existing === null) {
                throw new DdlException('Unknown column.');
            }

            $column = $this->columnFromInput($input, $existing->position, $existing->name, $types);
            $after = null;
            $first = false;
            $position = (string) ($input['position'] ?? '');

            if ($server->driver()->key() === 'mysql' && $position !== '') {
                if ($position === 'first') {
                    $first = true;
                } elseif (str_starts_with($position, 'after:')) {
                    $after = substr($position, 6);

                    if ($after === $column->name || $table->column($after) === null) {
                        throw new DdlException('Unknown column for AFTER.');
                    }
                }
            }

            $statement = $ddl->modifyColumn($table->name, $column, $table->schema, $after, $first);
            $summary = sprintf('Change column %s.%s.', $table->name, $column->name);
        } else {
            $column = $this->columnFromInput($input, count($table->columns) + 1, null, $types);

            if ($table->column($column->name) !== null) {
                throw new DdlException('That column already exists.');
            }

            $after = null;
            $first = false;
            $position = (string) ($input['position'] ?? '');

            if ($position === 'first') {
                $first = true;
            } elseif (str_starts_with($position, 'after:')) {
                $after = substr($position, 6);

                if ($table->column($after) === null) {
                    throw new DdlException('Unknown column for AFTER.');
                }
            }

            $statement = $ddl->addColumn($table->name, $column, $table->schema, $after, $first);
            $summary = sprintf('Add column %s.%s.', $table->name, $column->name);
        }

        return [[$statement], $summary, $structure($table->name)];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: list<DdlStatement>, 1: string, 2: string}
     */
    private function tableOptions(ServerConnection $server, string $catalog, array $input, Ddl $ddl, callable $structure): array
    {
        $table = $this->table($server, $catalog, (string) ($input['table'] ?? ''));
        $options = ['comment' => (string) ($input['comment'] ?? '')];

        if ($server->driver()->key() === 'mysql') {
            $engine = trim((string) ($input['engine'] ?? ''));
            $collation = trim((string) ($input['collation'] ?? ''));

            if ($engine !== '' && preg_match('/^[A-Za-z0-9_]{1,32}$/', $engine) !== 1) {
                throw new DdlException('Invalid storage engine.');
            }

            if ($collation !== '' && preg_match('/^[A-Za-z0-9_]{1,64}$/', $collation) !== 1) {
                throw new DdlException('Invalid collation.');
            }

            $options['engine'] = $engine !== '' ? $engine : null;
            $options['collation'] = $collation !== '' ? $collation : null;
        }

        return [
            [$ddl->tableOptions($table->name, $options, $table->schema)],
            'Change table options.',
            $structure($table->name),
        ];
    }

    /**
     * Add several columns in one preview/apply.
     *
     * @param array<string, mixed> $input
     * @return array{0: list<DdlStatement>, 1: string, 2: string}
     */
    private function addColumnsBatch(ServerConnection $server, string $catalog, array $input, Ddl $ddl, callable $structure): array
    {
        $table = $this->table($server, $catalog, (string) ($input['table'] ?? ''));
        $types = $server->driver()->types();
        $rows = (array) ($input['columns'] ?? []);
        $columns = [];
        $names = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $name = trim((string) ($row['name'] ?? ''));
            $type = trim((string) ($row['type'] ?? ''));

            if ($name === '' && $type === '') {
                continue;
            }

            if ($name === '' || $type === '') {
                throw new DdlException('Every new column needs a name and a type.');
            }

            $column = $this->columnFromInput($row, count($table->columns) + count($columns) + 1, null, $types);

            if ($table->column($column->name) !== null || in_array($column->name, $names, true)) {
                throw new DdlException('Duplicate column: ' . $column->name);
            }

            $names[] = $column->name;
            $columns[] = $column;
        }

        if ($columns === []) {
            throw new DdlException('Add at least one column.');
        }

        $position = (string) ($input['position'] ?? '');
        $statements = [];

        if ($position !== '' && $server->driver()->key() === 'mysql') {
            $after = null;
            $first = false;

            if ($position === 'first') {
                $first = true;
            } elseif (str_starts_with($position, 'after:')) {
                $after = substr($position, 6);

                if ($table->column($after) === null) {
                    throw new DdlException('Unknown column for AFTER.');
                }
            }

            foreach ($columns as $column) {
                $statements[] = $ddl->addColumn($table->name, $column, $table->schema, $after, $first);
                $first = false;
                $after = $column->name;
            }
        } else {
            $statements[] = $ddl->addColumns($table->name, $columns, $table->schema);
        }

        return [
            $statements,
            sprintf('Add %d column(s) to %s.', count($columns), $table->name),
            $structure($table->name),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: list<DdlStatement>, 1: string, 2: string}
     */
    private function dropColumn(ServerConnection $server, string $catalog, array $input, Ddl $ddl, callable $structure): array
    {
        $table = $this->table($server, $catalog, (string) ($input['table'] ?? ''));
        $column = $table->column((string) ($input['column'] ?? ''));

        if ($column === null) {
            throw new DdlException('Unknown column.');
        }

        return [
            [$ddl->dropColumn($table->name, $column->name, $table->schema)],
            sprintf('Drop column %s.%s.', $table->name, $column->name),
            $structure($table->name),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: list<DdlStatement>, 1: string, 2: string}
     */
    private function dropColumns(ServerConnection $server, string $catalog, array $input, Ddl $ddl, callable $structure): array
    {
        $table = $this->table($server, $catalog, (string) ($input['table'] ?? ''));
        $names = array_values(array_unique(array_map(
            static fn (mixed $name): string => trim((string) $name),
            (array) ($input['columns'] ?? []),
        )));
        $names = array_values(array_filter($names));

        if ($names === []) {
            throw new DdlException('Select at least one column.');
        }

        foreach ($names as $name) {
            if ($table->column($name) === null) {
                throw new DdlException('Unknown column: ' . $name);
            }
        }

        return [
            [$ddl->dropColumns($table->name, $names, $table->schema)],
            sprintf('Drop %d column(s) from %s.', count($names), $table->name),
            $structure($table->name),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: list<DdlStatement>, 1: string, 2: string}
     */
    private function addIndex(ServerConnection $server, string $catalog, array $input, Ddl $ddl, callable $structure): array
    {
        $table = $this->table($server, $catalog, (string) ($input['table'] ?? ''));
        $rawColumns = $input['columns'] ?? [];
        $columns = is_array($rawColumns)
            ? array_values(array_filter(array_map(static fn (mixed $column): string => trim((string) $column), $rawColumns)))
            : array_values(array_filter(array_map('trim', explode(',', (string) $rawColumns))));
        $requestedName = trim((string) ($input['name'] ?? ''));
        $name = $requestedName !== ''
            ? $this->identifier($requestedName, 'Index name')
            : substr(preg_replace('/[^A-Za-z0-9_]+/', '_', 'idx_' . $table->name . '_' . implode('_', $columns)), 0, 63);

        if ($columns === []) {
            throw new DdlException('Choose at least one column for the index.');
        }

        foreach ($columns as $column) {
            if ($table->column($column) === null) {
                throw new DdlException(sprintf('Unknown column: %s.', $column));
            }
        }

        $index = new Index(
            $name,
            (string) ($input['unique'] ?? '') !== '',
            'BTREE',
            array_map(static fn (string $column): IndexPart => new IndexPart($column), $columns),
        );

        return [[$ddl->addIndex($table->name, $index, $table->schema)], sprintf('Add index %s.', $name), $structure($table->name)];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: list<DdlStatement>, 1: string, 2: string}
     */
    private function dropIndex(ServerConnection $server, string $catalog, array $input, Ddl $ddl, callable $structure): array
    {
        $table = $this->table($server, $catalog, (string) ($input['table'] ?? ''));
        $name = (string) ($input['index'] ?? '');
        $index = null;

        foreach ($table->indexes as $candidate) {
            if ($candidate->name === $name) {
                $index = $candidate;
            }
        }

        if ($index === null) {
            throw new DdlException('Unknown index.');
        }

        return [[$ddl->dropIndex($table->name, $index, $table->schema)], sprintf('Drop index %s.', $name), $structure($table->name)];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: list<DdlStatement>, 1: string, 2: string}
     */
    private function addForeignKey(ServerConnection $server, string $catalog, array $input, Ddl $ddl, callable $structure): array
    {
        $table = $this->table($server, $catalog, (string) ($input['table'] ?? ''));
        $name = $this->identifier((string) ($input['name'] ?? ''), 'Constraint name');
        $columns = array_values(array_filter(array_map('trim', explode(',', (string) ($input['columns'] ?? '')))));
        $reference = (string) ($input['reference'] ?? '');

        if (preg_match('/^([A-Za-z0-9_]+)\.([A-Za-z0-9_]+)$/', $reference, $match) !== 1) {
            throw new DdlException('Choose a referenced table.');
        }

        $referencedColumns = array_values(array_filter(array_map('trim', explode(',', (string) ($input['referenced_columns'] ?? '')))));

        if ($columns === [] || $referencedColumns === []) {
            throw new DdlException('Choose columns on both sides of the key.');
        }

        foreach ($columns as $column) {
            if ($table->column($column) === null) {
                throw new DdlException(sprintf('Unknown column: %s.', $column));
            }
        }

        $foreignKey = new ForeignKey(
            $name,
            $columns,
            $match[1],
            $match[2],
            $referencedColumns,
            (string) ($input['on_delete'] ?? 'RESTRICT'),
            (string) ($input['on_update'] ?? 'RESTRICT'),
        );

        return [
            [$ddl->addForeignKey($table->name, $foreignKey, $table->schema)],
            sprintf('Add foreign key %s.', $name),
            $structure($table->name),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: list<DdlStatement>, 1: string, 2: string}
     */
    private function dropForeignKey(ServerConnection $server, string $catalog, array $input, Ddl $ddl, callable $structure): array
    {
        $table = $this->table($server, $catalog, (string) ($input['table'] ?? ''));
        $name = (string) ($input['foreign_key'] ?? '');
        $foreignKey = null;

        foreach ($table->foreignKeys as $candidate) {
            if ($candidate->name === $name) {
                $foreignKey = $candidate;
            }
        }

        if ($foreignKey === null) {
            throw new DdlException('Unknown foreign key.');
        }

        return [
            [$ddl->dropForeignKey($table->name, $foreignKey, $table->schema)],
            sprintf('Drop foreign key %s.', $name),
            $structure($table->name),
        ];
    }

    /**
     * @param array<string, mixed> $input
     */
    private function columnFromInput(array $input, int $position, ?string $forcedName = null, ?array $types = null): Column
    {
        if ($types === null) {
            $types = (new MySqlDriver())->types();
        }

        $name = $forcedName ?? $this->identifier((string) ($input['name'] ?? ''), 'Column name');
        $type = trim((string) ($input['type'] ?? ''));
        $safeCustomType = preg_match(
            '/^[A-Za-z][A-Za-z0-9_ ]{0,40}(\\(\\d{1,4}(,\\s?\\d{1,4})?\\))?( unsigned)?$/i',
            $type,
        ) === 1;

        if (!in_array($type, $types, true) && !$safeCustomType) {
            throw new DdlException('Unsupported column type.');
        }

        $default = trim((string) ($input['default'] ?? ''));

        return new Column(
            name: $name,
            position: $position,
            rawType: $type,
            family: (new TypeClassifier())->family($type, preg_match('/^([a-z]+)/i', $type, $m) === 1 ? $m[1] : $type),
            nullable: (string) ($input['nullable'] ?? '') !== '',
            default: $default === '' ? null : $default,
            autoIncrement: (string) ($input['auto_increment'] ?? '') !== '',
            generated: false,
            comment: trim((string) ($input['comment'] ?? '')),
        );
    }

    private function table(ServerConnection $server, string $catalog, string $name): Table
    {
        $schema = $this->currentSchema($server, $catalog);
        $table = $server->schema($catalog, $schema)->table($name);

        if ($table === null) {
            throw new DdlException('Unknown table.');
        }

        return $table;
    }

    private function identifier(string $value, string $label): string
    {
        $value = trim($value);

        if (preg_match('/^[A-Za-z0-9_]{1,64}$/', $value) !== 1) {
            throw new DdlException(sprintf('%s must be 1-64 letters, digits or underscores.', $label));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $pending
     */
    private function remember(string $token, array $pending): void
    {
        $current = $_SESSION[self::SESSION_KEY] ?? [];
        $current = is_array($current) ? $current : [];

        foreach ($current as $key => $entry) {
            if (!is_array($entry) || (time() - (int) ($entry['time'] ?? 0)) > self::TTL) {
                unset($current[$key]);
            }
        }

        $current[$token] = $pending;
        $_SESSION[self::SESSION_KEY] = array_slice($current, -5, null, true);
    }
}
