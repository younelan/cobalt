<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\Query\QueryBuilder;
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
            'database_url' => $request->url($base),
            'sql_url' => $request->url('/sql?database=' . rawurlencode($catalog)),
        ]));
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
