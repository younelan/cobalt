<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\Import\SqlScriptParser;
use Cobalt\Db\Query\QueryBuilder;
use Cobalt\Db\Query\QueryBuilderParser;
use Cobalt\Db\Sql\SqlRunner;
use Cobalt\Db\Schema\Schema;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use Throwable;

final class QueryBuilderController extends Controller
{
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
                $columns[] = ['name' => $column->name, 'type' => $column->rawType, 'pk' => in_array($column, $table->primaryKeyColumns(), true)];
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
            'run_url' => $request->url($base . '/query/run'),
            'build_url' => $request->url($base . '/query/build'),
            'run_sql_url' => $request->url($base . '/query/run-sql'),
            'parse_url' => $request->url($base . '/query/parse'),
            'schema_url' => $request->url('/sql/schema?database=' . rawurlencode($catalog)),
            'database_url' => $request->url($base),
            'sql_url' => $request->url('/sql?database=' . rawurlencode($catalog)),
        ]));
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

    public function runSql(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $sql = trim((string) ($request->post['sql'] ?? ''));
        $statements = (new SqlScriptParser())->parse($sql);

        if (count($statements) !== 1 || preg_match('/^\s*select\b/i', $statements[0]) !== 1) {
            return Response::json(['ok' => false, 'message' => 'The SQL view only runs a single read-only SELECT.'], 422);
        }

        if (preg_match('/\binto\b/i', $statements[0]) === 1) {
            return Response::json(['ok' => false, 'message' => 'The SQL view does not allow SELECT ... INTO.'], 422);
        }

        if ($server->driver()->key() === 'mysql') {
            $server->pdo()->exec('USE ' . $server->driver()->quote($catalog));
        }

        $result = (new SqlRunner($server->pdo()))->run($statements[0]);

        if ($result->error !== null) {
            return Response::json(['ok' => false, 'message' => $result->error], 422);
        }

        $rows = [];

        foreach ($result->rows as $row) {
            $rows[] = array_combine($result->columns, $row) ?: [];
        }

        return Response::json([
            'ok' => true,
            'sql' => $statements[0],
            'columns' => $result->columns,
            'rows' => $rows,
            'count' => count($rows),
            'truncated' => $result->truncated,
        ]);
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
