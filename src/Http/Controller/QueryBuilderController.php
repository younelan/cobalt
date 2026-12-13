<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\Import\SqlScriptParser;
use Cobalt\Db\Query\QueryActionBuilder;
use Cobalt\Db\Query\QueryActionParser;
use Cobalt\Db\Query\QueryBuilder;
use Cobalt\Db\Query\QueryBuilderParser;
use Cobalt\Db\Sql\SqlRunner;
use Cobalt\Db\Sql\SqlSafety;
use Cobalt\Db\Schema\Schema;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use PDO;
use Throwable;

final class QueryBuilderController extends Controller
{
    public function start(Request $request): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        return Response::html($this->view->render('query/types.html.twig', [
            'server' => $this->serverInfo($server),
            'database_url' => $request->url('/query/database'),
        ]));
    }

    public function database(Request $request): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $type = (string) ($request->query['type'] ?? 'select');
        $databases = [];

        foreach ($this->catalogs($server) as $catalog) {
            $databases[] = [
                'name' => $catalog,
                'url' => $request->url('/databases/' . rawurlencode($catalog) . '/query?type=' . rawurlencode($type)),
            ];
        }

        return Response::html($this->view->render('query/database.html.twig', [
            'server' => $this->serverInfo($server),
            'databases' => $databases,
            'type' => $type,
        ]));
    }

    public function index(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $schema = $this->querySchema($server, $catalog);
        $tables = [];

        foreach ($schema->tables as $table) {
            $columns = [];

            foreach ($table->columns as $column) {
                $columns[] = [
                    'name' => $column->name,
                    'type' => $column->rawType,
                    'pk' => in_array($column, $table->primaryKeyColumns(), true),
                    'auto' => $column->autoIncrement,
                ];
            }

            $fks = [];

            foreach ($table->foreignKeys as $key) {
                $fks[] = [
                    'from' => $table->name,
                    'columns' => $key->columns,
                    'to' => $key->referencedTable,
                    'toColumns' => $key->referencedColumns,
                    'name' => $key->name,
                ];
            }

            $tables[] = ['name' => $table->name, 'columns' => $columns, 'fks' => $fks];
        }

        $data = json_encode(
            ['tables' => $tables],
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE,
        );

        $base = '/databases/' . rawurlencode($catalog);

        return Response::html($this->view->render('query/builder.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'schema_name' => $schema->name,
            'builder_data' => $data,
            'query_type' => (string) ($request->query['type'] ?? 'select'),
            'draft_sql' => (string) ($request->query['sql'] ?? ''),
            'console_url' => $request->url('/sql?database=' . rawurlencode($catalog)),
            'check_url' => $request->url($base . '/query/check'),
            'run_url' => $request->url($base . '/query/run'),
            'build_url' => $request->url($base . '/query/build'),
            'run_sql_url' => $request->url($base . '/query/run-sql'),
            'parse_url' => $request->url($base . '/query/parse'),
            'action_parse_url' => $request->url($base . '/query/parse-action'),
            'action_preview_url' => $request->url($base . '/query/action/preview'),
            'action_run_url' => $request->url($base . '/query/action/run'),
            'schema_url' => $request->url('/sql/schema?database=' . rawurlencode($catalog)),
            'database_url' => $request->url($base),
            'sql_url' => $request->url('/sql?database=' . rawurlencode($catalog)),
        ]));
    }

    public function actionPreview(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;

        try {
            $builder = new QueryActionBuilder($server->pdo(), $server->driver(), $this->querySchema($server, $catalog));
            $built = $builder->build($request->post);

            return Response::json([
                'ok' => true,
                'sql' => $built['sql'],
                'warnings' => $built['warnings'],
                'requires_all' => $built['requires_all'],
                'matched' => $builder->count($request->post),
                'sample' => $builder->sample($request->post),
            ]);
        } catch (Throwable $failed) {
            return Response::json(['ok' => false, 'message' => $failed->getMessage()], 422);
        }
    }

    public function actionRun(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;

        if ((string) ($request->post['confirm'] ?? '') !== '1') {
            return Response::json(['ok' => false, 'message' => 'Confirm the action before running it.'], 422);
        }

        try {
            $builder = new QueryActionBuilder($server->pdo(), $server->driver(), $this->querySchema($server, $catalog));
            $built = $builder->build($request->post);

            if ($built['requires_all'] && (string) ($request->post['ack_all'] ?? '') !== '1') {
                return Response::json(['ok' => false, 'message' => 'This action affects every row. Acknowledge that before running it.'], 422);
            }

            $result = $builder->execute($request->post);
            $this->cache?->clear();

            return Response::json(['ok' => true, 'affected' => $result['affected'], 'sql' => $result['sql']]);
        } catch (Throwable $failed) {
            return Response::json(['ok' => false, 'message' => $failed->getMessage()], 422);
        }
    }

    public function build(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;

        try {
            $result = (new QueryBuilder($server->driver(), $this->querySchema($server, $catalog)))->build($request->post);

            return Response::json(['ok' => true, 'sql' => $result['sql'], 'columns' => $result['columns']]);
        } catch (Throwable $failed) {
            return Response::json(['ok' => false, 'message' => $failed->getMessage()], 422);
        }
    }

    public function parse(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $sql = (string) ($request->post['sql'] ?? '');

        try {
            $schema = $this->querySchema($server, $catalog);
            $spec = (new QueryBuilderParser($schema))->parse($sql);
            $normalized = (new QueryBuilder($server->driver(), $schema))->build($spec);

            return Response::json(['ok' => true, 'spec' => $spec, 'sql' => $normalized['sql']]);
        } catch (Throwable $failed) {
            return Response::json(['ok' => false, 'message' => $failed->getMessage()], 422);
        }
    }

    public function check(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;

        try {
            $built = (new QueryBuilder($server->driver(), $this->querySchema($server, $catalog)))->build($request->post);
            $explain = $server->driver()->key() === 'pgsql'
                ? 'EXPLAIN (FORMAT TEXT) ' . $built['sql']
                : 'EXPLAIN ' . $built['sql'];
            $statement = $server->pdo()->query($explain);
            $columns = [];

            for ($index = 0; $index < $statement->columnCount(); $index++) {
                $columns[] = (string) $statement->getColumnMeta($index)['name'];
            }

            $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
            $warnings = [];

            $hasFilter = false;

            if (is_array($request->post['filters']['rules'] ?? null) && $request->post['filters']['rules'] !== []) {
                $hasFilter = true;
            }

            foreach ((array) ($request->post['fields'] ?? []) as $field) {
                if (is_array($field) && trim((string) ($field['criteria'] ?? '')) !== '') {
                    $hasFilter = true;
                    break;
                }
            }

            if (!$hasFilter) {
                $warnings[] = 'No filter is set. The query will return the first rows up to the limit.';
            }

            if ((int) ($request->post['limit'] ?? 500) > 1000) {
                $warnings[] = 'The limit is high, so this query may take longer.';
            }

            return Response::json([
                'ok' => true,
                'sql' => $built['sql'],
                'columns' => $columns,
                'rows' => $rows,
                'warnings' => $warnings,
            ]);
        } catch (Throwable $failed) {
            return Response::json(['ok' => false, 'message' => $failed->getMessage()], 422);
        }
    }

    public function parseAction(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $sql = (string) ($request->post['sql'] ?? '');

        try {
            $spec = (new QueryActionParser($this->querySchema($server, $catalog)))->parse($sql);

            return Response::json(['ok' => true, 'spec' => $spec]);
        } catch (Throwable $failed) {
            return Response::json(['ok' => false, 'message' => $failed->getMessage()], 422);
        }
    }

    public function runSql(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $sql = trim((string) ($request->post['sql'] ?? ''));
        $console = (string) ($request->post['console'] ?? '') === '1';
        $statements = (new SqlScriptParser())->parse($sql);

        if ($statements === []) {
            return Response::json(['ok' => false, 'message' => 'Enter a statement.'], 422);
        }

        if (count($statements) > 50) {
            return Response::json(['ok' => false, 'message' => 'Run at most 50 statements at once.'], 422);
        }

        $types = array_map($this->statementType(...), $statements);
        $writes = array_values(array_filter($types, static fn (string $type): bool => $type !== 'SELECT'));
        $findings = $console ? SqlSafety::findings($sql) : [];

        if ($console && $writes !== [] && (string) ($request->post['confirm'] ?? '') !== '1') {
            return Response::json([
                'ok' => false,
                'needs_confirm' => true,
                'needs_ack' => $findings !== [],
                'types' => array_values(array_unique($types)),
                'findings' => $findings,
                'message' => 'This statement changes data. Confirm before running it.',
            ]);
        }

        if ($console && $findings !== [] && (string) ($request->post['ack'] ?? '') !== '1') {
            return Response::json([
                'ok' => false,
                'needs_confirm' => true,
                'needs_ack' => true,
                'types' => array_values(array_unique($types)),
                'findings' => $findings,
                'message' => 'This statement can destroy data. Acknowledge it before running it.',
            ]);
        }

        if ($server->driver()->key() === 'mysql') {
            $server->pdo()->exec('USE ' . $server->driver()->quote($catalog));
        }

        $sets = [];
        $runner = new SqlRunner($server->pdo());
        $ok = true;
        $message = null;

        foreach ($statements as $index => $statement) {
            $type = $types[$index];
            $entry = [
                'sql' => $statement,
                'type' => $type,
                'columns' => [],
                'rows' => [],
                'affected' => 0,
                'count' => 0,
                'truncated' => false,
                'error' => null,
            ];

            if (!$console && $type !== 'SELECT') {
                $entry['error'] = 'The SQL tab currently runs SELECT statements only. Use the Console type for writes.';
            } elseif (!$console && preg_match('/\binto\b/i', $statement) === 1) {
                $entry['error'] = 'SELECT ... INTO is not allowed here.';
            } else {
                $result = $runner->run($statement);

                if ($result->error !== null) {
                    $entry['error'] = $result->error;
                } else {
                    foreach ($result->rows as $row) {
                        $entry['rows'][] = array_combine($result->columns, $row) ?: [];
                    }

                    $entry['columns'] = $result->columns;
                    $entry['affected'] = $result->affected;
                    $entry['count'] = count($entry['rows']);
                    $entry['truncated'] = $result->truncated;
                }
            }

            $sets[] = $entry;

            if ($entry['error'] !== null) {
                $ok = false;
                $message = 'Statement ' . ($index + 1) . ': ' . $entry['error'];
                break;
            }
        }

        $first = $sets[0];
        $this->cache?->clear();

        return Response::json([
            'ok' => $ok,
            'console' => $console,
            'sql' => $sql,
            'message' => $message,
            'types' => array_values(array_unique($types)),
            'sets' => $sets,
            'columns' => $first['columns'],
            'rows' => $first['rows'],
            'count' => $first['count'],
            'truncated' => $first['truncated'],
        ], $ok || count($statements) > 1 ? 200 : 422);
    }

    private function statementType(string $sql): string
    {
        if (preg_match('/^\s*([a-zA-Z]+)/', $sql, $match) !== 1) {
            return 'SQL';
        }

        $first = strtoupper($match[1]);

        return match ($first) {
            'SELECT', 'SHOW', 'DESCRIBE', 'DESC', 'EXPLAIN' => 'SELECT',
            'INSERT', 'REPLACE' => 'INSERT',
            'UPDATE' => 'UPDATE',
            'DELETE' => 'DELETE',
            'CREATE' => 'CREATE',
            'ALTER' => 'ALTER',
            'DROP' => 'DROP',
            'TRUNCATE' => 'TRUNCATE',
            'WITH' => 'WITH',
            default => $first,
        };
    }

    public function run(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;

        try {
            $schema = $this->querySchema($server, $catalog);
            $builder = new QueryBuilder($server->driver(), $schema);
            $result = $builder->build($request->post);
            $statement = $server->pdo()->query($result['sql']);
            $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);

            return Response::json([
                'ok' => true,
                'sql' => $result['sql'],
                'columns' => $result['columns'],
                'rows' => $rows,
                'count' => count($rows),
            ]);
        } catch (Throwable $failed) {
            return Response::json(['ok' => false, 'message' => $failed->getMessage()], 422);
        }
    }

    private function querySchema($server, string $catalog): Schema
    {
        $schema = $this->currentSchema($server, $catalog);

        return $server->schema($catalog, $schema);
    }
}
