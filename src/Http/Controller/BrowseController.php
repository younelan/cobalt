<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\Browse\TableBrowser;
use Cobalt\Db\Schema\Table;
use Cobalt\Db\ServerConnection;
use Cobalt\Http\HttpException;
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
        $schema = $server->schema($catalog);
        $query = trim((string) ($request->query['q'] ?? ''));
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
                'comment' => $table->comment,
            ];
        }

        return Response::html($this->view->render('browse/database.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'tables' => $tables,
            'total' => count($schema->tables),
            'query' => $query,
        ]));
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

        $browser = new TableBrowser($server->pdo(), $table);
        $total = $browser->count($filterColumn, $filter, $exact);
        $pages = max(1, (int) ceil($total / $size));
        $page = min($page, $pages);
        $offset = ($page - 1) * $size;

        $rows = $browser->rows($size, $offset, $sort, $direction, $filterColumn, $filter, $exact);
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

        return Response::html($this->view->render('browse/table.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'table' => $table,
            'columns' => $table->columns,
            'rows' => $rows,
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
    public function structure(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;

        return Response::html($this->view->render('browse/structure.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'table' => $table,
            'size' => self::bytes($table->bytes),
        ]));
    }

    /**
     * @param array<string, string> $params
     * @return array{0: ServerConnection, 1: string}|Response
     */
    private function resolveDatabase(Request $request, array $params): array|Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $catalog = (string) ($params['catalog'] ?? '');

        if (!in_array($catalog, $this->catalogs($server), true)) {
            throw new HttpException(404, 'Unknown database');
        }

        return [$server, $catalog];
    }

    /**
     * @param array<string, string> $params
     * @return array{0: ServerConnection, 1: string, 2: Table}|Response
     */
    private function resolveTable(Request $request, array $params): array|Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $name = (string) ($params['table'] ?? '');
        $table = $server->schema($catalog)->table($name);

        if ($table === null) {
            throw new HttpException(404, 'Unknown table');
        }

        return [$server, $catalog, $table];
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
        $url = $request->url('/databases/' . rawurlencode($catalog) . '/' . rawurlencode($table));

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
