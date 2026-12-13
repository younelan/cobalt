<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\Compare\SchemaComparator;
use Cobalt\Db\Compare\SchemaDiff;
use Cobalt\Db\ConnectionFailed;
use Cobalt\Db\Ddl\MigrationPlanner;
use Cobalt\Db\MetadataCache;
use Cobalt\Db\ServerConnection;
use Cobalt\Http\Auth;
use Cobalt\Http\HttpException;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use Cobalt\View\View;

final class CompareController
{
    /** @var list<string>|null */
    private ?array $catalogs = null;

    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly MetadataCache $cache,
    ) {
    }

    public function index(Request $request): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $catalogs = $this->catalogs($server);
        $left = (string) ($request->query['left'] ?? '');
        $right = (string) ($request->query['right'] ?? '');

        if ($left !== '' && $right !== '' && in_array($left, $catalogs, true) && in_array($right, $catalogs, true)) {
            return Response::redirect($request->url($this->comparePath($left, $right)));
        }

        // With at least two databases, clicking Compare should land on a comparison rather
        // than an empty form. The form lives on the summary page, so it stays changeable.
        if (count($catalogs) >= 2) {
            return Response::redirect($request->url($this->comparePath(
                $left !== '' ? $left : $catalogs[0],
                $right !== '' ? $right : $catalogs[1],
            )));
        }

        return Response::html($this->view->render('compare/index.html.twig', [
            'server' => $this->serverInfo($server),
            'catalogs' => $catalogs,
            'groups' => $this->groups($catalogs),
            'left' => $left,
            'right' => $right,
        ]));
    }

    /**
     * @param array<string, string> $params
     */
    public function summary(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        [$left, $right] = $this->pair($server, $params);
        $diff = (new SchemaComparator())->compare($server->schema($left), $server->schema($right));

        return Response::html($this->view->render('compare/summary.html.twig', [
            'server' => $this->serverInfo($server),
            'catalogs' => $this->catalogs($server),
            'groups' => $this->groups($this->catalogs($server)),
            'left' => $left,
            'right' => $right,
            'tables' => $diff->tables,
            'counts' => $diff->counts(),
        ]));
    }

    /**
     * @param array<string, string> $params
     */
    public function detail(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        [$left, $right] = $this->pair($server, $params);
        $tableName = (string) ($params['table'] ?? '');
        $leftSchema = $server->schema($left);
        $rightSchema = $server->schema($right);
        $leftTable = $leftSchema->table($tableName);

        if ($leftTable === null) {
            throw new HttpException(404, 'No such table in either database');
        }

        $with = (string) ($request->query['with'] ?? $tableName);
        $rightTable = $rightSchema->table($with);

        if ($rightTable === null && $with !== $tableName) {
            throw new HttpException(404, 'No such table in the target database');
        }

        $table = (new SchemaComparator())->compareNamed($leftTable, $rightTable, $tableName);

        return Response::html($this->view->render('compare/detail.html.twig', [
            'server' => $this->serverInfo($server),
            'left' => $left,
            'right' => $right,
            'table' => $table,
            'with' => $with,
            'right_tables' => array_map(
                static fn ($table): string => $table->name,
                $rightSchema->tables,
            ),
            'statements' => (new MigrationPlanner())->statements(
                new SchemaDiff($leftSchema, $rightSchema, [$table]),
                [$tableName],
            ),
            'summary_url' => $request->url($this->comparePath($left, $right)),
        ]));
    }

    public function sql(Request $request): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $left = (string) ($request->post['left'] ?? '');
        $right = (string) ($request->post['right'] ?? '');
        $selected = $request->post['tables'] ?? [];
        $selected = is_array($selected)
            ? array_values(array_filter($selected, static fn (mixed $name): bool => is_string($name)))
            : [];

        foreach ([$left, $right] as $catalog) {
            if (!in_array($catalog, $this->catalogs($server), true)) {
                throw new HttpException(404, 'Unknown database');
            }
        }

        $diff = (new SchemaComparator())->compare($server->schema($left), $server->schema($right));
        $statements = (new MigrationPlanner())->statements($diff, $selected === [] ? null : $selected);

        return Response::html($this->view->render('compare/sql.html.twig', [
            'server' => $this->serverInfo($server),
            'left' => $left,
            'right' => $right,
            'selected' => $selected,
            'statements' => $statements,
            'summary_url' => $request->url($this->comparePath($left, $right)),
        ]));
    }

    private function connect(Request $request): ServerConnection|Response
    {
        $credentials = $this->auth->credentials();

        if ($credentials === null) {
            return Response::redirect($request->url('/login'));
        }

        try {
            return ServerConnection::open($credentials, $this->cache);
        } catch (ConnectionFailed $failed) {
            $this->auth->logout();

            return Response::redirect($request->url('/login') . '?error=' . rawurlencode($failed->reason));
        }
    }

    /**
     * @param array<string, string> $params
     * @return array{0: string, 1: string}
     */
    private function pair(ServerConnection $server, array $params): array
    {
        $left = (string) ($params['left'] ?? '');
        $right = (string) ($params['right'] ?? '');
        $catalogs = $this->catalogs($server);

        if (!in_array($left, $catalogs, true) || !in_array($right, $catalogs, true)) {
            throw new HttpException(404, 'Unknown database');
        }

        return [$left, $right];
    }

    /**
     * @return list<string>
     */
    private function catalogs(ServerConnection $server): array
    {
        return $this->catalogs ??= $server->introspector()->catalogs();
    }

    /**
     * @return array{label: string, user: string, version: string}
     */
    private function serverInfo(ServerConnection $server): array
    {
        return [
            'label' => $server->credentials->serverLabel(),
            'user' => $server->currentUser(),
            'version' => $server->version(),
        ];
    }

    private function comparePath(string $left, string $right): string
    {
        return '/compare/' . rawurlencode($left) . '/' . rawurlencode($right);
    }

    /**
     * Group databases by the part before "__", the way cobalt has always presented them.
     *
     * @param list<string> $catalogs
     * @return array<string, list<string>>
     */
    private function groups(array $catalogs): array
    {
        $groups = [];

        foreach ($catalogs as $catalog) {
            $prefix = str_contains($catalog, '__') ? (string) strstr($catalog, '__', true) : '';
            $groups[$prefix][] = $catalog;
        }

        ksort($groups);

        return $groups;
    }
}
