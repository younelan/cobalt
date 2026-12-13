<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Http\Request;
use Cobalt\Http\Response;

/**
 * Relationship diagram for one database/schema. Layout, zoom and drag are client-side; the data is
 * the introspected schema, and adding a relationship goes through the normal DDL preview.
 */
final class DiagramController extends Controller
{
    public function index(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $schemaName = $this->currentSchema($server, $catalog);
        $schema = $server->schema($catalog, $schemaName);
        $tables = [];

        foreach ($schema->tables as $table) {
            $tables[$table->name] = $table;
        }

        $nodes = [];
        $edges = [];
        $columnsByTable = [];

        foreach ($tables as $table) {
            $primary = array_map(
                static fn ($column): string => $column->name,
                $table->primaryKeyColumns(),
            );
            $foreign = [];

            foreach ($table->foreignKeys as $key) {
                foreach ($key->columns as $columnName) {
                    $foreign[] = $columnName;
                }
            }

            $columns = [];

            foreach ($table->columns as $column) {
                $columns[] = [
                    'name' => $column->name,
                    'type' => $column->rawType,
                    'nullable' => $column->nullable,
                    'pk' => in_array($column->name, $primary, true),
                    'fk' => in_array($column->name, $foreign, true),
                ];
            }

            $columnsByTable[$table->name] = array_map(
                static fn (array $column): string => $column['name'],
                $columns,
            );
            $base = '/databases/' . rawurlencode($catalog) . '/' . rawurlencode($table->name);
            $nodes[] = [
                'name' => $table->name,
                'rows' => $table->rows,
                'columns' => $columns,
                'structureUrl' => $request->url($base . '/structure'),
                'addColumnUrl' => $request->url($base . '/ddl/columns/add'),
            ];

            foreach ($table->foreignKeys as $key) {
                if (!isset($tables[$key->referencedTable])) {
                    continue;
                }

                $edges[] = [
                    'name' => $key->name,
                    'from' => $table->name,
                    'fromColumns' => $key->columns,
                    'to' => $key->referencedTable,
                    'toColumns' => $key->referencedColumns,
                    'onDelete' => $key->onDelete,
                    'onUpdate' => $key->onUpdate,
                ];
            }
        }

        $diagram = json_encode(
            ['tables' => $nodes, 'edges' => $edges],
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE,
        );

        $prefixedTables = [];
        $prefix = $server->driver()->key() === 'pgsql' ? $schema->name : $catalog;

        foreach ($tables as $name => $table) {
            $prefixedTables[] = $prefix . '.' . $name;
        }

        return Response::html($this->view->render('browse/diagram.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'schema' => $schemaName,
            'node_count' => count($nodes),
            'edge_count' => count($edges),
            'diagram' => $diagram,
            'nodes' => $nodes,
            'relationships' => $edges,
            'tables' => array_values(array_map(static fn (string $name): string => $name, array_keys($tables))),
            'table_refs' => $prefixedTables,
            'columns_by_table' => json_encode($columnsByTable, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP),
            'diagram_url' => $request->url('/databases/' . rawurlencode($catalog) . '/diagram'),
            'database_url' => $request->url('/databases/' . rawurlencode($catalog)),
            'preview_url' => $request->url('/databases/' . rawurlencode($catalog) . '/ddl/preview'),
        ]));
    }
}
