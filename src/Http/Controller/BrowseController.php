<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\Browse\TableBrowser;
use Cobalt\Db\RowKey;
use PDO;
use Cobalt\Http\Request;
use Cobalt\Http\Response;

final class BrowseController extends Controller
{
    private const PAGE_SIZES = [25, 50, 100];

    /**
     * @param array<string, string> $params
     */
    public function database(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $recent = array_values(array_filter((array) ($_SESSION['cobalt_recent_databases'] ?? []), static fn (string $name): bool => $name !== $catalog));
        array_unshift($recent, $catalog);
        $_SESSION['cobalt_recent_databases'] = array_slice($recent, 0, 8);
        $currentSchema = $this->currentSchema($server, $catalog);
        $schema = $server->schema($catalog, $currentSchema);
        $schemaList = [];

        foreach ($server->schemas($catalog) as $name) {
            $schemaList[] = [
                'name' => $name,
                'tables' => count($name === $currentSchema ? $schema->tables : $server->schema($catalog, $name)->tables),
            ];
        }

        $query = trim((string) ($request->query['q'] ?? ''));
        $sort = (string) ($request->query['sort'] ?? 'name');
        $sort = in_array($sort, ['name', 'engine', 'rows', 'size', 'comment'], true) ? $sort : 'name';
        $direction = ($request->query['dir'] ?? '') === 'desc' ? 'desc' : 'asc';
        $tables = [];

        foreach ($schema->tables as $table) {
            if ($query !== '' && stripos($table->name, $query) === false) {
                continue;
            }

            $tables[] = [
                'name' => $table->name,
                'engine' => $table->engine,
                'rows' => $table->rows,
                'size' => self::bytes($table->bytes),
                'bytes' => $table->bytes,
                'comment' => $table->comment,
            ];
        }

        usort($tables, static function (array $a, array $b) use ($sort, $direction): int {
            $result = match ($sort) {
                'rows', 'bytes' => $a[$sort] <=> $b[$sort],
                default => strnatcasecmp((string) $a[$sort], (string) $b[$sort]),
            };

            return $direction === 'desc' ? -$result : $result;
        });

        $sortUrls = [];

        foreach (['name', 'engine', 'rows', 'size', 'comment'] as $field) {
            $params = $request->query;
            $params['sort'] = $field;
            $params['dir'] = $sort === $field && $direction === 'asc' ? 'desc' : 'asc';
            $sortUrls[$field] = $request->url('/databases/' . rawurlencode($catalog) . '?' . http_build_query($params));
        }

        $targetDatabases = array_values(array_diff(array_column($server->databases(), 'name'), [$catalog]));
        sort($targetDatabases);
        $message = match ((string) ($request->query['msg'] ?? '')) {
            'bulk_emptied' => 'Selected tables emptied.',
            'bulk_dropped' => 'Selected tables dropped.',
            'bulk_copied' => 'Selected tables copied.',
            'bulk_moved' => 'Selected tables moved.',
            'sql_imported' => 'SQL import completed.',
            'database_copied' => 'Database copied.',
            'sqlite_imported' => 'SQLite import completed.',
            default => null,
        };

        return Response::html($this->view->render('browse/database.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'tables' => $tables,
            'total' => count($schema->tables),
            'query' => $query,
            'sort' => $sort,
            'direction' => $direction,
            'sort_urls' => $sortUrls,
            'schema_list' => $schemaList,
            'current_schema' => $currentSchema,
            'bulk_url' => $request->url('/databases/' . rawurlencode($catalog) . '/tables/bulk'),
            'target_databases' => $targetDatabases,
            'is_pgsql' => $server->driver()->key() === 'pgsql',
            'message' => $message,
        ]));
    }

    /**
     * @param array<string, string> $params
     */
    public function selectSchema(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $schema = (string) ($request->post['schema'] ?? '');

        if (in_array($schema, $server->schemas($catalog), true)) {
            $_SESSION['cobalt_schema'][$catalog] = $schema;
        }

        return Response::redirect($request->url('/databases/' . rawurlencode($catalog)));
    }

    /**
     * @param array<string, string> $params
     */
    public function table(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;

        $size = $this->pageSize($request);
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $sort = $this->stringParam($request, 'sort');
        $direction = strtolower((string) ($request->query['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $filterColumn = $this->stringParam($request, 'col');
        $filter = trim((string) ($request->query['q'] ?? ''));
        $exact = filter_var($request->query['exact'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($filterColumn !== null && $table->column($filterColumn) === null) {
            $filterColumn = null;
        }

        if ($sort !== null && $table->column($sort) === null) {
            $sort = null;
        }

        $browser = new TableBrowser($server->pdo(), $table, $server->driver());
        $total = $browser->count($filterColumn, $filter, $exact);
        $pages = max(1, (int) ceil($total / $size));
        $page = min($page, $pages);
        $offset = ($page - 1) * $size;

        $rows = $browser->rows($size, $offset, $sort, $direction, $filterColumn, $filter, $exact);
        $primaryKey = $table->primaryKeyColumns();

        if ($primaryKey !== []) {
            foreach ($rows as $index => $row) {
                $keyValues = [];

                foreach ($primaryKey as $column) {
                    $keyValues[$column->name] = $row['raw'][$column->name] ?? null;
                }

                $rows[$index]['key'] = RowKey::encode($keyValues);
            }
        }

        $state = [
            'size' => $size,
            'sort' => $sort,
            'dir' => $direction,
            'col' => $filterColumn,
            'q' => $filter !== '' ? $filter : null,
            'exact' => $exact ? '1' : null,
        ];

        $sortUrls = [];

        foreach ($table->columns as $column) {
            $nextDirection = ($sort === $column->name && $direction === 'asc') ? 'desc' : 'asc';
            $sortUrls[$column->name] = $this->gridUrl($request, $catalog, $table->name, array_merge($state, [
                'sort' => $column->name,
                'dir' => $nextDirection,
                'page' => null,
            ]));
        }

        $baseUrl = $this->gridUrl($request, $catalog, $table->name, []);
        $message = match ($request->query['msg'] ?? null) {
            'inserted' => 'Row inserted.',
            'updated' => 'Row updated.',
            'deleted' => 'Row deleted.',
            'duplicated' => 'Row duplicated.',
            default => null,
        };

        return Response::html($this->view->render('browse/table.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'table' => $table,
            'columns' => $table->columns,
            'rows' => $rows,
            'has_primary_key' => $primaryKey !== [],
            'message' => $message,
            'can_insert' => $server->privileges()?->allows('INSERT', $catalog, $table->name) ?? true,
            'can_update' => $server->privileges()?->allows('UPDATE', $catalog, $table->name) ?? true,
            'can_delete' => $server->privileges()?->allows('DELETE', $catalog, $table->name) ?? true,
            'export_url' => $this->tableUrl($request, $catalog, $table->name) . '/export.csv',
            'cell_url' => $this->tableUrl($request, $catalog, $table->name) . '/cell',
            'bulk_delete_url' => $this->tableUrl($request, $catalog, $table->name) . '/rows/delete',
            'bulk_duplicate_url' => $this->tableUrl($request, $catalog, $table->name) . '/rows/duplicate',
            'editable' => $primaryKey !== [] && ($server->privileges()?->allows('UPDATE', $catalog, $table->name) ?? true),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'size' => $size,
            'sort' => $sort,
            'dir' => $direction,
            'col' => $filterColumn,
            'q' => $filter,
            'exact' => $exact,
            'filtered' => $filterColumn !== null && $filter !== '',
            'first' => $total === 0 ? 0 : $offset + 1,
            'last' => min($offset + $size, $total),
            'sort_urls' => $sortUrls,
            'base_url' => $baseUrl,
            'prev_url' => $page > 1 ? $this->gridUrl($request, $catalog, $table->name, array_merge($state, ['page' => $page - 1])) : null,
            'next_url' => $page < $pages ? $this->gridUrl($request, $catalog, $table->name, array_merge($state, ['page' => $page + 1])) : null,
            'size_urls' => array_combine(
                self::PAGE_SIZES,
                array_map(
                    fn (int $sizeOption): string => $this->gridUrl($request, $catalog, $table->name, array_merge($state, ['size' => $sizeOption, 'page' => null])),
                    self::PAGE_SIZES,
                ),
            ),
        ]));
    }

    /**
     * @param array<string, string> $params
     */
    public function export(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $quote = $server->driver()->quote(...);
        $orderColumns = $table->primaryKeyColumns() !== [] ? $table->primaryKeyColumns() : array_slice($table->columns, 0, 1);
        $order = implode(', ', array_map(static fn ($column): string => $quote($column->name), $orderColumns));
        $sql = 'SELECT * FROM ' . $quote($table->schema) . '.' . $quote($table->name) . ($order !== '' ? ' ORDER BY ' . $order : '');
        $headers = array_map(static fn ($column): string => $column->name, $table->columns);
        $pdo = $server->pdo();
        $filename = preg_replace('/[^A-Za-z0-9_.-]+/', '_', $table->name) . '.csv';

        return Response::stream(static function () use ($pdo, $sql, $headers): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, $headers, ',', '"', '');
            $statement = $pdo->query($sql);

            while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
                fputcsv($output, array_values($row), ',', '"', '');
            }

            fclose($output);
        }, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * @param array<string, string> $params
     */
    public function structure(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $base = $this->tableUrl($request, $catalog, $table->name);
        $columnKeys = [];

        foreach ($table->columns as $column) {
            $columnKeys[$column->name] = [];
        }

        foreach ($table->indexes as $index) {
            $label = $index->isPrimary() ? 'PRI' : ($index->unique ? 'UNQ' : 'IDX');

            foreach ($index->columnNames() as $columnName) {
                if (isset($columnKeys[$columnName]) && !in_array($label, $columnKeys[$columnName], true)) {
                    $columnKeys[$columnName][] = $label;
                }
            }
        }

        foreach ($table->foreignKeys as $key) {
            foreach ($key->columns as $columnName) {
                if (isset($columnKeys[$columnName]) && !in_array('FK', $columnKeys[$columnName], true)) {
                    $columnKeys[$columnName][] = 'FK';
                }
            }
        }

        $message = match ((string) ($request->query['msg'] ?? '')) {
            'changed' => 'Schema changed.',
            'renamed' => 'Table renamed.',
            'truncated' => 'Table emptied.',
            'maintained' => 'Maintenance completed.',
            default => null,
        };

        return Response::html($this->view->render('browse/structure.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'table' => $table,
            'size' => self::bytes($table->bytes),
            'table_details' => $server->driver()->tableDetails($server->pdo(), $table->schema, $table->name),
            'column_keys' => $columnKeys,
            'message' => $message,
            'maintenance_error' => ($request->query['msg'] ?? '') === 'maintenance_failed' ? (string) ($request->query['detail'] ?? '') : null,
            'is_pgsql' => $server->driver()->key() === 'pgsql',
            'can_alter' => $server->privileges()?->allows('ALTER', $catalog, $table->name) ?? true,
            'current_url' => $base . '/structure',
            'preview_url' => $request->url('/databases/' . rawurlencode($catalog) . '/ddl/preview'),
            'add_column_url' => $base . '/ddl/columns/add',
            'add_index_url' => $base . '/ddl/index/add',
            'add_fk_url' => $base . '/ddl/foreign-key/add',
            'rename_url' => $base . '/rename',
            'truncate_url' => $base . '/truncate',
            'drop_url' => $base . '/drop',
            'maintain_url' => $base . '/maintain',
            'maintenance_actions' => $server->driver()->key() === 'pgsql'
                ? ['optimize' => 'Vacuum analyze', 'analyze' => 'Analyze']
                : ['optimize' => 'Optimize', 'analyze' => 'Analyze', 'check' => 'Check'],
        ]));
    }

    private function pageSize(Request $request): int
    {
        $size = (int) ($request->query['size'] ?? 50);

        return in_array($size, self::PAGE_SIZES, true) ? $size : 50;
    }

    private function stringParam(Request $request, string $key): ?string
    {
        $value = $request->query[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param array<string, string|int|null> $params
     */
    private function gridUrl(Request $request, string $catalog, string $table, array $params): string
    {
        $params = array_filter($params, static fn (mixed $value): bool => $value !== null && $value !== '');
        $url = $this->tableUrl($request, $catalog, $table);

        return $params === [] ? $url : $url . '?' . http_build_query($params);
    }

    private static function bytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '—';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) $bytes;
        $unit = 0;

        while ($value >= 1024 && $unit < count($units) - 1) {
            $value /= 1024;
            $unit++;
        }

        return ($unit === 0 ? (string) (int) $value : number_format($value, 1)) . ' ' . $units[$unit];
    }
}
