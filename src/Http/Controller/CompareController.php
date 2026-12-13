<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\Compare\SchemaComparator;
use Cobalt\Db\Compare\SchemaDiff;
use Cobalt\Db\Ddl\MigrationPlanner;
use Cobalt\Db\ServerConnection;
use Cobalt\Http\HttpException;
use Cobalt\Http\Request;
use Cobalt\Http\Response;

final class CompareController extends Controller
{
    private const PENDING_KEY = 'migration_pending';
    private const PENDING_TTL = 600;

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
        $diff = (new SchemaComparator())->compare(
            $server->forCatalog($left)->schema($left),
            $server->forCatalog($right)->schema($right),
        );

        $lists = ['missing_in_source' => [], 'missing_in_target' => [], 'mismatched' => []];

        foreach ($diff->tables as $table) {
            if ($table->status === \Cobalt\Db\Compare\TableDiff::MISSING_LEFT) {
                $lists['missing_in_source'][] = $table->name;
            } elseif ($table->status === \Cobalt\Db\Compare\TableDiff::MISSING_RIGHT) {
                $lists['missing_in_target'][] = $table->name;
            } elseif ($table->status === \Cobalt\Db\Compare\TableDiff::DIFFERENT) {
                $lists['mismatched'][] = $table->name;
            }
        }

        return Response::html($this->view->render('compare/summary.html.twig', [
            'server' => $this->serverInfo($server),
            'catalogs' => $this->catalogs($server),
            'groups' => $this->groups($this->catalogs($server)),
            'left' => $left,
            'right' => $right,
            'tables' => $diff->tables,
            'counts' => $diff->counts(),
            'lists' => $lists,
            'totals' => [
                'source' => count($diff->left->tables),
                'target' => count($diff->right->tables),
            ],
            'message' => ($request->query['msg'] ?? null) === 'applied' ? 'Migration applied.' : null,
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
        $leftSchema = $server->forCatalog($left)->schema($left);
        $rightSchema = $server->forCatalog($right)->schema($right);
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

        $diff = (new SchemaComparator())->compare(
            $server->forCatalog($left)->schema($left),
            $server->forCatalog($right)->schema($right),
        );

        if ($selected === []) {
            return Response::html($this->view->render('compare/apply.html.twig', [
                'server' => $this->serverInfo($server),
                'left' => $left,
                'right' => $right,
                'selected' => [],
                'statements' => [],
                'error' => 'Select at least one table to migrate.',
                'summary_url' => $request->url($this->comparePath($left, $right)),
            ]), 422);
        }

        $statements = (new MigrationPlanner($server->ddl()))->statements($diff, $selected, $server->driver()->defaultSchema($right));

        $token = bin2hex(random_bytes(16));
        $pending = $_SESSION[self::PENDING_KEY] ?? [];
        $pending = is_array($pending) ? $pending : [];

        foreach ($pending as $key => $entry) {
            if (!is_array($entry) || (time() - (int) ($entry['time'] ?? 0)) > self::PENDING_TTL) {
                unset($pending[$key]);
            }
        }

        $pending[$token] = [
            'left' => $left,
            'right' => $right,
            'statements' => array_map(static fn ($statement): array => [
                'sql' => $statement->sql,
                'destructive' => $statement->destructive,
                'warnings' => $statement->warnings,
            ], $statements),
            'time' => time(),
        ];

        $_SESSION[self::PENDING_KEY] = array_slice($pending, -5, null, true);

        return Response::html($this->view->render('compare/apply.html.twig', [
            'server' => $this->serverInfo($server),
            'left' => $left,
            'right' => $right,
            'selected' => $selected,
            'statements' => $statements,
            'token' => $token,
            'transactional' => $server->capabilities()->ddlInTransaction,
            'destructive_count' => count(array_filter($statements, static fn ($statement): bool => $statement->destructive)),
            'summary_url' => $request->url($this->comparePath($left, $right)),
        ]));
    }

    public function apply(Request $request): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $token = (string) ($request->post['token'] ?? '');
        $pending = $_SESSION[self::PENDING_KEY][$token] ?? null;

        if (!is_array($pending) || (time() - (int) ($pending['time'] ?? 0)) > self::PENDING_TTL) {
            throw new HttpException(404, 'This migration has expired. Build it again.');
        }

        unset($_SESSION[self::PENDING_KEY][$token]);

        $left = (string) ($pending['left'] ?? '');
        $right = (string) ($pending['right'] ?? '');
        $summaryUrl = $request->url($this->comparePath($left, $right));
        $applyUrl = $summaryUrl;

        $applied = 0;
        $failedSql = null;
        $error = null;
        $target = $server->forCatalog($right);
        $transactional = $target->capabilities()->ddlInTransaction;

        if ($transactional) {
            $target->pdo()->beginTransaction();
        }

        foreach ($pending['statements'] as $statement) {
            try {
                $target->pdo()->exec($statement['sql']);
                $applied++;
            } catch (\PDOException $exception) {
                $error = $exception->getMessage();
                $failedSql = $statement['sql'];
                break;
            }
        }

        if ($transactional) {
            if ($error === null) {
                $target->pdo()->commit();
            } else {
                $target->pdo()->rollBack();
            }
        }

        $this->cache?->clear();

        if ($error !== null) {
            return Response::html($this->view->render('compare/apply.html.twig', [
                'server' => $this->serverInfo($server),
                'left' => $left,
                'right' => $right,
                'selected' => [],
                'statements' => [],
                'error' => $error,
                'failed_sql' => $failedSql,
                'applied' => $applied,
                'transactional' => $transactional,
                'summary_url' => $summaryUrl,
            ]), 500);
        }

        return Response::redirect($summaryUrl . (str_contains($summaryUrl, '?') ? '&' : '?') . 'msg=applied');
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
