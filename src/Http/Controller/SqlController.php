<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\DatabaseError;
use Cobalt\Db\RowKey;
use Cobalt\Db\Schema\Column;
use Cobalt\Db\ServerConnection;
use Cobalt\Db\Sql\SqlResult;
use Cobalt\Db\Sql\SqlRunner;
use Cobalt\Db\Sql\SqlSafety;
use Cobalt\Db\Sql\ValueDisplay;
use Cobalt\Http\Request;
use Cobalt\Http\Response;

final class SqlController extends Controller
{
    private const HISTORY_KEY = 'sql_history';
    private const HISTORY_LIMIT = 10;

    /**
     * @param array<string, string> $params
     */
    public function index(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $database = (string) ($request->query['database'] ?? $_SESSION['sql_last_database'] ?? '');

        if (!in_array($database, $this->catalogs($server), true)) {
            $database = '';
        }

        $sql = $request->query['sql'] ?? $_SESSION['sql_last'] ?? '';

        return $this->render($server, $request, [
            'database' => $database,
            'sql' => (string) $sql,
        ]);
    }

    public function run(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $sql = trim((string) ($request->post['sql'] ?? ''));
        $database = (string) ($request->post['database'] ?? '');

        if (!in_array($database, $this->catalogs($server), true)) {
            $database = '';
        }

        if ($sql === '') {
            return $this->render($server, $request, [
                'database' => $database,
                'sql' => '',
                'error' => 'Enter a statement.',
            ]);
        }

        $findings = SqlSafety::findings($sql);

        if ($findings !== [] && ((string) ($request->post['confirm'] ?? '') !== '1' || (string) ($request->post['ack'] ?? '') !== '1')) {
            $first = $findings[0];

            return $this->render($server, $request, [
                'database' => $database,
                'sql' => $sql,
                'destructive' => $sql,
                'destructive_kind' => $first['kind'],
                'destructive_object' => $first['object'],
                'destructive_count' => count($findings),
                'destructive_key' => $this->destructiveKey($first['kind']),
            ]);
        }

        $_SESSION['sql_last'] = $sql;
        $_SESSION['sql_last_database'] = $database;

        if ($database !== '') {
            if ($server->driver()->key() === 'pgsql') {
                $server = $server->forCatalog($database);
            } else {
                $server->pdo()->exec('USE ' . $server->driver()->quote($database));
            }
        }

        $result = (new SqlRunner($server->pdo()))->run($sql);
        $this->record($sql, $result);
        $errorKey = null;

        if ($result->error !== null) {
            $errorKey = DatabaseError::key(
                $server->driver()->key(),
                $result->errorSqlState,
                $result->errorDriverCode,
                $result->error,
            );
        }

        return $this->render($server, $request, [
            'database' => $database,
            'sql' => $sql,
            'result' => $result,
            'error_key' => $errorKey,
            'editable' => $this->editableResult($server, $database, $sql, $result, $request),
        ]);
    }

    public function schema(Request $request): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $database = (string) ($request->query['database'] ?? '');

        if ($database === '' || !in_array($database, $this->catalogs($server), true)) {
            return Response::json(['tables' => [], 'schema' => null]);
        }

        if ($server->driver()->key() === 'pgsql') {
            $server = $server->forCatalog($database);
        }

        $schema = $server->schema($database, $this->currentSchema($server, $database));
        $tables = [];

        foreach ($schema->tables as $table) {
            $columns = [];

            foreach ($table->columns as $column) {
                $columns[] = [
                    'name' => $column->name,
                    'type' => $column->rawType,
                    'family' => $column->family,
                ];
            }

            $tables[] = ['name' => $table->name, 'columns' => $columns];
        }

        return Response::json(['tables' => $tables, 'schema' => $schema->name]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function render(ServerConnection $server, Request $request, array $data): Response
    {
        $result = $data['result'] ?? null;
        $display = new ValueDisplay();
        $rows = [];

        if ($result instanceof SqlResult) {
            foreach ($result->rows as $row) {
                $rows[] = array_map(static fn (mixed $value): array => $display->format($value), $row);
            }
        }

        return Response::html($this->view->render('sql/index.html.twig', [
            'server' => $this->serverInfo($server),
            'catalogs' => $this->catalogs($server),
            'database' => $data['database'] ?? '',
            'sql' => $data['sql'] ?? '',
            'error' => $data['error'] ?? null,
            'result' => $result,
            'destructive' => $data['destructive'] ?? null,
            'destructive_kind' => $data['destructive_kind'] ?? null,
            'destructive_object' => $data['destructive_object'] ?? null,
            'destructive_count' => $data['destructive_count'] ?? 0,
            'destructive_key' => $data['destructive_key'] ?? null,
            'error_key' => $data['error_key'] ?? null,
            'rows' => $rows,
            'history' => $_SESSION[self::HISTORY_KEY] ?? [],
            'editable' => $data['editable'] ?? null,
            'last_sql' => $_SESSION['sql_last'] ?? '',
            'builder_url' => ($data['database'] ?? '') !== ''
                ? $request->url('/databases/' . rawurlencode((string) $data['database']) . '/query')
                : null,
        ]));
    }

    /**
     * SQL results are inline-editable only for a simple single-table SELECT whose primary key
     * columns are present unchanged in the result.
     *
     * @return array{table: string, cell_url: string, columns: array<string, array{family: string, type: string, nullable: bool, generated: bool, has_default: bool, is_pk: bool}>, keys: list<string>}|null
     */
    private function editableResult(ServerConnection $server, string $database, string $sql, SqlResult $result, Request $request): ?array
    {
        if ($database === '' || !$result->hasRows() || preg_match('/^\s*select\b/i', $sql) !== 1) {
            return null;
        }

        if (preg_match('/\b(join|union|group\s+by|having|distinct|for\s+update|into)\b/i', $sql) === 1) {
            return null;
        }

        if (preg_match('/\bfrom\s+([`"\[]?)([A-Za-z0-9_$.]+)\1(?:\s+(?:as\s+)?[A-Za-z_][A-Za-z0-9_]*)?/i', $sql, $match) !== 1) {
            return null;
        }

        $qualified = $match[2];

        if (str_contains($qualified, ',')) {
            return null;
        }

        $parts = explode('.', str_replace(['`', '"', '[', ']'], '', $qualified));
        $name = array_pop($parts);
        $schemaName = $parts !== [] ? array_pop($parts) : $this->currentSchema($server, $database);
        $table = $server->schema($database, $schemaName)->table($name);

        if ($table === null || $table->primaryKeyColumns() === []) {
            return null;
        }

        if ($server->privileges() !== null && !$server->privileges()->allows('UPDATE', $database, $table->name)) {
            return null;
        }

        $positions = [];

        foreach ($result->columns as $index => $column) {
            $positions[$column] = $index;
        }

        $keys = [];

        foreach ($result->rows as $row) {
            $values = [];

            foreach ($table->primaryKeyColumns() as $column) {
                if (!isset($positions[$column->name])) {
                    return null;
                }

                $values[$column->name] = $row[$positions[$column->name]] ?? null;
            }

            try {
                $keys[] = RowKey::encode($values);
            } catch (\Throwable) {
                return null;
            }
        }

        $columns = [];
        $primary = array_map(static fn (Column $column): string => $column->name, $table->primaryKeyColumns());

        foreach ($table->columns as $column) {
            $columns[$column->name] = [
                'family' => $column->family,
                'type' => $column->rawType,
                'nullable' => $column->nullable,
                'generated' => $column->generated,
                'has_default' => $column->default !== null,
                'is_pk' => in_array($column->name, $primary, true),
            ];
        }

        return [
            'table' => $table->name,
            'cell_url' => $request->url('/databases/' . rawurlencode($database) . '/' . rawurlencode($table->name) . '/cell'),
            'columns' => $columns,
            'keys' => $keys,
        ];
    }

    private function destructiveKey(string $kind): string
    {
        return match ($kind) {
            'drop_database' => 'This statement drops a database.',
            'drop_schema' => 'This statement drops a schema.',
            'drop_table' => 'This statement drops a table.',
            'truncate' => 'This statement truncates a table.',
            'delete_without_where' => 'This statement deletes rows without a WHERE clause.',
            'update_without_where' => 'This statement updates rows without a WHERE clause.',
            'alter_drop' => 'This statement drops a column, index, or constraint.',
            'replace' => 'This statement can replace existing rows.',
            default => 'This statement contains a destructive operation.',
        };
    }

    private function record(string $sql, SqlResult $result): void
    {
        $history = $_SESSION[self::HISTORY_KEY] ?? [];
        $history = is_array($history) ? $history : [];

        array_unshift($history, [
            'sql' => $sql,
            'time' => date('H:i:s'),
            'duration' => $result->durationMs,
            'failed' => $result->error !== null,
            'summary' => $result->error !== null
                ? 'error'
                : ($result->hasRows() ? count($result->rows) . ' rows' : $result->affected . ' affected'),
        ]);

        $_SESSION[self::HISTORY_KEY] = array_slice($history, 0, self::HISTORY_LIMIT);
    }
}
