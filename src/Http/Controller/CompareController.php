<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\Compare\ColumnDiff;
use Cobalt\Db\Compare\ForeignKeyDiff;
use Cobalt\Db\Compare\IndexDiff;
use Cobalt\Db\Compare\SchemaComparator;
use Cobalt\Db\Compare\TableDiff;
use Cobalt\Db\Compare\SchemaDiff;
use Cobalt\Db\Ddl\MigrationPlanner;
use PDO;
use Cobalt\Db\Schema\Schema;
use Cobalt\Db\Schema\Table;
use Cobalt\Db\ServerConnection;
use Cobalt\Http\HttpException;
use Cobalt\Http\Request;
use Cobalt\Http\Response;

final class CompareController extends Controller
{
    private const PENDING_KEY = 'migration_pending';
    private const PENDING_TTL = 600;
    private const FIX_KEY = 'compare_fix_pending';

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
        $diff = $this->diff($server, $left, $right);
        [$leftSchema, $rightSchema] = $this->schemaNames($server, $left, $right);

        return Response::html($this->view->render('compare/summary.html.twig', [
            'left_schema' => $leftSchema,
            'right_schema' => $rightSchema,
            'server' => $this->serverInfo($server),
            'catalogs' => $this->catalogs($server),
            'groups' => $this->groups($this->catalogs($server)),
            'message' => match ((string) ($request->query['msg'] ?? '')) {
                'applied' => 'Migration applied.',
                'harmonized' => 'Harmonization applied.',
                default => null,
            },
        ] + $this->resultsData($diff, $left, $right)));
    }

    /**
     * Fragment used by the compare page's dynamic reload.
     *
     * @param array<string, string> $params
     */
    public function results(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        [$left, $right] = $this->pair($server, $params);
        $diff = $this->diff($server, $left, $right);
        [$leftSchema, $rightSchema] = $this->schemaNames($server, $left, $right);
        $data = $this->resultsData($diff, $left, $right);
        $data['left_schema'] = $leftSchema;
        $data['right_schema'] = $rightSchema;

        return Response::html($this->view->render('compare/_results.html.twig', $data));
    }

    /**
     * One table row, summary or detailed, replaced in place by the compare script.
     *
     * @param array<string, string> $params
     */
    public function row(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        [$left, $right] = $this->pair($server, $params);
        $name = (string) ($params['table'] ?? '');
        $view = ($request->query['view'] ?? '') === 'details' ? 'details' : 'summary';
        $with = trim((string) ($request->query['with'] ?? ''));
        [$leftSchemaName, $rightSchemaName] = $this->schemaNames($server, $left, $right);
        $leftSchema = $server->forCatalog($left)->schema($left, $leftSchemaName);
        $rightSchema = $server->forCatalog($right)->schema($right, $rightSchemaName);
        $leftTable = $leftSchema->table($name);

        if ($leftTable === null) {
            $rightTable = $rightSchema->table($name);

            if ($rightTable === null) {
                throw new HttpException(404, 'No such table');
            }

            $columns = array_map(
                static fn ($column): ColumnDiff => new ColumnDiff($column->name, ColumnDiff::MISSING_LEFT, null, $column),
                $rightTable->columns,
            );
            $indexes = array_map(
                static fn ($index): IndexDiff => new IndexDiff($index->name, IndexDiff::MISSING_LEFT, null, $index),
                $rightTable->indexes,
            );
            $foreignKeys = array_map(
                static fn ($key): ForeignKeyDiff => new ForeignKeyDiff($key->name, ForeignKeyDiff::MISSING_LEFT, null, $key),
                $rightTable->foreignKeys,
            );
            $table = new TableDiff($name, TableDiff::MISSING_LEFT, null, $rightTable, $columns, $indexes, $foreignKeys);
            $with = '';
        } else {
            $compareWith = $with !== '' ? $rightSchema->table($with) : null;

            if ($with !== '' && $compareWith === null) {
                throw new HttpException(404, 'No such table in the target database');
            }

            $table = (new SchemaComparator())->compareNamed($leftTable, $compareWith, $name);
        }

        return Response::html($this->view->render('compare/_row.html.twig', [
            'row' => $this->rowData($table, $with, $rightSchema, $view, $left, $right),
        ]));
    }

    public function fixPreview(Request $request): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $left = (string) ($request->post['left'] ?? '');
        $right = (string) ($request->post['right'] ?? '');
        $catalogs = $this->catalogs($server);

        if (!in_array($left, $catalogs, true) || !in_array($right, $catalogs, true) || $left === $right) {
            throw new HttpException(400, 'Choose two different databases.');
        }

        $diff = $this->diff($server, $left, $right);
        [$leftSchema, $rightSchema] = $this->schemaNames($server, $left, $right);
        $actions = $request->post['actions_json'] ?? $request->post['actions'] ?? [];

        if (is_string($actions)) {
            $decodedActions = json_decode($actions, true);
            $actions = is_array($decodedActions) ? $decodedActions : [];
        }

        $actions = is_array($actions) ? $actions : [];

        try {
            $plan = $this->fixPlan($server, $left, $right, $diff, $leftSchema, $rightSchema, $actions);
        } catch (\Throwable $failed) {
            throw new HttpException(422, $failed->getMessage());
        }

        $token = bin2hex(random_bytes(24));
        $_SESSION[self::FIX_KEY] = [
            'token' => $token,
            'left' => $left,
            'right' => $right,
            'left_schema' => $leftSchema,
            'right_schema' => $rightSchema,
            'statements' => $plan['statements'],
            'data' => $plan['data'],
            'actions' => $plan['actions'],
            'expires' => time() + self::PENDING_TTL,
        ];

        return Response::html($this->view->render('compare/fix.html.twig', [
            'server' => $this->serverInfo($server),
            'left' => $left,
            'right' => $right,
            'left_schema' => $leftSchema,
            'right_schema' => $rightSchema,
            'token' => $token,
            'statements' => $plan['statements'],
            'data' => $plan['data'],
            'actions' => $plan['actions'],
            'summary_url' => $request->url($this->comparePath($left, $right)),
            'error' => null,
            'failed_sql' => null,
            'applied' => 0,
        ]));
    }

    public function fixApply(Request $request): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $pending = (array) ($_SESSION[self::FIX_KEY] ?? []);
        unset($_SESSION[self::FIX_KEY]);

        if ($pending === [] || ($pending['expires'] ?? 0) < time() || !hash_equals((string) ($pending['token'] ?? ''), (string) ($request->post['token'] ?? ''))) {
            throw new HttpException(422, 'This harmonization preview has expired. Start again from Compare.');
        }

        $applied = 0;

        foreach ((array) ($pending['statements'] ?? []) as $statement) {
            $side = $statement['side'] === 'source' ? $pending['left'] : $pending['right'];
            $connection = $server->forCatalog($side);

            try {
                $connection->pdo()->exec($statement['sql']);
                $applied++;
            } catch (\Throwable $failed) {
                return Response::html($this->view->render('compare/fix.html.twig', [
                    'server' => $this->serverInfo($server),
                    'left' => $pending['left'],
                    'right' => $pending['right'],
                    'left_schema' => $pending['left_schema'],
                    'right_schema' => $pending['right_schema'],
                    'token' => '',
                    'statements' => $pending['statements'],
                    'data' => $pending['data'],
                    'actions' => $pending['actions'],
                    'summary_url' => $request->url($this->comparePath($pending['left'], $pending['right'])),
                    'error' => $failed->getMessage(),
                    'failed_sql' => $statement['sql'],
                    'applied' => $applied,
                ]));
            }
        }

        $this->cache?->clear();

        foreach ((array) ($pending['data'] ?? []) as $copy) {
            try {
                $this->copyData(
                    $server,
                    $copy['from'],
                    $copy['to'],
                    $copy['from_schema'],
                    $copy['to_schema'],
                    $copy['table'],
                );
            } catch (\Throwable $failed) {
                return Response::html($this->view->render('compare/fix.html.twig', [
                    'server' => $this->serverInfo($server),
                    'left' => $pending['left'],
                    'right' => $pending['right'],
                    'left_schema' => $pending['left_schema'],
                    'right_schema' => $pending['right_schema'],
                    'token' => '',
                    'statements' => $pending['statements'],
                    'data' => $pending['data'],
                    'actions' => $pending['actions'],
                    'summary_url' => $request->url($this->comparePath($pending['left'], $pending['right'])),
                    'error' => $failed->getMessage(),
                    'failed_sql' => 'Copy data for ' . $copy['table'],
                    'applied' => $applied,
                ]));
            }
        }

        $this->cache?->clear();

        return Response::redirect($request->url($this->comparePath($pending['left'], $pending['right']) . '?msg=harmonized'));
    }

    /**
     * @param array<string, mixed> $actions
     * @return array{statements: list<array<string, mixed>>, data: list<array<string, string>>, actions: list<array<string, string>>}
     */
    private function fixPlan(ServerConnection $server, string $left, string $right, SchemaDiff $diff, ?string $leftSchema, ?string $rightSchema, array $actions): array
    {
        $leftSchema = $leftSchema ?: $left;
        $rightSchema = $rightSchema ?: $right;
        $rows = [];
        $statements = [];
        $data = [];
        $chosen = [];
        $reverse = null;

        foreach ($diff->tables as $table) {
            $rows[$table->name] = $table;
        }

        $reverseDiff = function () use (&$reverse, $server, $left, $right, $leftSchema, $rightSchema): SchemaDiff {
            if ($reverse === null) {
                $reverse = (new SchemaComparator())->compare(
                    $server->forCatalog($right)->schema($right, $rightSchema),
                    $server->forCatalog($left)->schema($left, $leftSchema),
                );
            }

            return $reverse;
        };

        $entries = [];

        if (array_is_list($actions)) {
            foreach ($actions as $entry) {
                if (is_array($entry)) {
                    $entries[] = $entry;
                }
            }
        } else {
            foreach ($actions as $tableName => $action) {
                $entries[] = ['table' => (string) $tableName, 'kind' => 'table', 'action' => (string) $action];
            }
        }

        foreach ($entries as $entry) {
            $tableName = (string) ($entry['table'] ?? '');
            $action = (string) ($entry['action'] ?? '');
            $kind = (string) ($entry['kind'] ?? 'table');
            $name = (string) ($entry['name'] ?? '');

            if ($action === '' || $action === 'none' || !isset($rows[$tableName])) {
                continue;
            }

            $table = $rows[$tableName];

            if ($kind !== 'table') {
                $this->fixItem($server, $table, $kind, $name, $action, $left, $right, $leftSchema, $rightSchema, $statements, $chosen);
                continue;
            }

            $status = $table->status;
            $allowed = match ($status) {
                TableDiff::MISSING_LEFT => ['copy_source', 'copy_source_data', 'delete_target'],
                TableDiff::MISSING_RIGHT => ['copy_target', 'copy_target_data', 'delete_source'],
                TableDiff::DIFFERENT => ['match_source', 'match_target'],
                default => [],
            };

            if (!in_array($action, $allowed, true)) {
                throw new \RuntimeException('That action is not available for ' . $tableName . '.');
            }

            $chosen[] = ['table' => $tableName, 'action' => $action, 'label' => $this->fixActionLabel($action)];
            $side = 'target';
            $plannerDiff = $diff;

            switch ($action) {
                case 'copy_source':
                case 'copy_source_data':
                    $side = 'source';
                    $plannerDiff = $reverseDiff();
                    break;
                case 'delete_source':
                    $side = 'source';
                    $statements[] = $this->statementFor($server, $side, $server->forCatalog($left)->ddl()->dropTable($tableName, $leftSchema), $tableName);
                    continue 2;
                case 'delete_target':
                    $statements[] = $this->statementFor($server, $side, $server->forCatalog($right)->ddl()->dropTable($tableName, $rightSchema), $tableName);
                    continue 2;
                case 'copy_target':
                case 'copy_target_data':
                    $side = 'target';
                    break;
                case 'match_target':
                    $side = 'source';
                    $plannerDiff = $reverseDiff();
                    break;
                case 'match_source':
                    $side = 'target';
                    break;
                default:
                    throw new \RuntimeException('Unknown fix action for ' . $tableName . '.');
            }

            $planner = new MigrationPlanner($server->forCatalog($side)->ddl());

            foreach ($planner->statements($plannerDiff, [$tableName], $side === 'source' ? $leftSchema : $rightSchema) as $statement) {
                $statements[] = $this->statementFor($server, $side, $statement, $tableName);
            }

            if (str_ends_with($action, '_data')) {
                $data[] = [
                    'from' => $side === 'target' ? $left : $right,
                    'to' => $side === 'target' ? $right : $left,
                    'from_schema' => $side === 'target' ? $leftSchema : $rightSchema,
                    'to_schema' => $side === 'target' ? $rightSchema : $leftSchema,
                    'table' => $tableName,
                ];
            }
        }

        return ['statements' => $statements, 'data' => $data, 'actions' => $chosen];
    }

    private function fixItemLabel(string $action, string $status): string
    {
        if ($status === 'changed') {
            return $action === 'use_source' ? 'Use source version' : 'Use target version';
        }

        if ($status === 'missing_right') {
            return $action === 'use_source' ? 'Add to target' : 'Remove from source';
        }

        return $action === 'use_source' ? 'Remove from target' : 'Add to source';
    }

    /**
     * @param list<array<string, mixed>> $statements
     * @param list<array<string, string>> $chosen
     */
    private function fixItem(ServerConnection $server, TableDiff $table, string $kind, string $name, string $action, string $left, string $right, string $leftSchema, string $rightSchema, array &$statements, array &$chosen): void
    {
        if (!in_array($action, ['use_source', 'use_target'], true) || $table->status !== TableDiff::DIFFERENT) {
            throw new \RuntimeException('Choose a valid direction for ' . $table->name . '.');
        }

        $sourceDdl = $server->forCatalog($left)->ddl();
        $targetDdl = $server->forCatalog($right)->ddl();

        if ($kind === 'column') {
            $column = $this->findByName($table->columns, $name);

            if ($column === null) {
                throw new \RuntimeException('Unknown column: ' . $name);
            }

            $chosen[] = ['table' => $table->name, 'action' => $action, 'label' => $this->fixItemLabel($action, $column->status)];

            if ($action === 'use_source') {
                if ($column->status === ColumnDiff::CHANGED && $column->left !== null) {
                    $statements[] = $this->statementFor($server, 'target', $targetDdl->modifyColumn($table->name, $column->left, $rightSchema), $table->name);
                } elseif ($column->status === ColumnDiff::MISSING_RIGHT && $column->left !== null) {
                    $statements[] = $this->statementFor($server, 'target', $targetDdl->addColumn($table->name, $column->left, $rightSchema), $table->name);
                } elseif ($column->status === ColumnDiff::MISSING_LEFT && $column->right !== null) {
                    $statements[] = $this->statementFor($server, 'target', $targetDdl->dropColumn($table->name, $column->right->name, $rightSchema), $table->name);
                }
            } else {
                if ($column->status === ColumnDiff::CHANGED && $column->right !== null) {
                    $statements[] = $this->statementFor($server, 'source', $sourceDdl->modifyColumn($table->name, $column->right, $leftSchema), $table->name);
                } elseif ($column->status === ColumnDiff::MISSING_RIGHT && $column->left !== null) {
                    $statements[] = $this->statementFor($server, 'source', $sourceDdl->dropColumn($table->name, $column->left->name, $leftSchema), $table->name);
                } elseif ($column->status === ColumnDiff::MISSING_LEFT && $column->right !== null) {
                    $statements[] = $this->statementFor($server, 'source', $sourceDdl->addColumn($table->name, $column->right, $leftSchema), $table->name);
                }
            }
            return;
        }

        if ($kind === 'index') {
            $index = $this->findByName($table->indexes, $name);

            if ($index === null) {
                throw new \RuntimeException('Unknown index: ' . $name);
            }

            $chosen[] = ['table' => $table->name, 'action' => $action, 'label' => $this->fixItemLabel($action, $index->status)];

            if ($action === 'use_source') {
                if ($index->status === IndexDiff::CHANGED && $index->right !== null && $index->left !== null) {
                    $statements[] = $this->statementFor($server, 'target', $targetDdl->dropIndex($table->name, $index->right, $rightSchema), $table->name);
                    $statements[] = $this->statementFor($server, 'target', $targetDdl->addIndex($table->name, $index->left, $rightSchema), $table->name);
                } elseif ($index->status === IndexDiff::MISSING_RIGHT && $index->left !== null) {
                    $statements[] = $this->statementFor($server, 'target', $targetDdl->addIndex($table->name, $index->left, $rightSchema), $table->name);
                } elseif ($index->status === IndexDiff::MISSING_LEFT && $index->right !== null) {
                    $statements[] = $this->statementFor($server, 'target', $targetDdl->dropIndex($table->name, $index->right, $rightSchema), $table->name);
                }
            } else {
                if ($index->status === IndexDiff::CHANGED && $index->left !== null && $index->right !== null) {
                    $statements[] = $this->statementFor($server, 'source', $sourceDdl->dropIndex($table->name, $index->left, $leftSchema), $table->name);
                    $statements[] = $this->statementFor($server, 'source', $sourceDdl->addIndex($table->name, $index->right, $leftSchema), $table->name);
                } elseif ($index->status === IndexDiff::MISSING_RIGHT && $index->left !== null) {
                    $statements[] = $this->statementFor($server, 'source', $sourceDdl->dropIndex($table->name, $index->left, $leftSchema), $table->name);
                } elseif ($index->status === IndexDiff::MISSING_LEFT && $index->right !== null) {
                    $statements[] = $this->statementFor($server, 'source', $sourceDdl->addIndex($table->name, $index->right, $leftSchema), $table->name);
                }
            }
            return;
        }

        if ($kind === 'foreign_key') {
            $key = $this->findByName($table->foreignKeys, $name);

            if ($key === null) {
                throw new \RuntimeException('Unknown foreign key: ' . $name);
            }

            $chosen[] = ['table' => $table->name, 'action' => $action, 'label' => $this->fixItemLabel($action, $key->status)];

            if ($action === 'use_source') {
                if ($key->status === ForeignKeyDiff::CHANGED && $key->right !== null && $key->left !== null) {
                    $statements[] = $this->statementFor($server, 'target', $targetDdl->dropForeignKey($table->name, $key->right, $rightSchema), $table->name);
                    $statements[] = $this->statementFor($server, 'target', $targetDdl->addForeignKey($table->name, $key->left, $rightSchema), $table->name);
                } elseif ($key->status === ForeignKeyDiff::MISSING_RIGHT && $key->left !== null) {
                    $statements[] = $this->statementFor($server, 'target', $targetDdl->addForeignKey($table->name, $key->left, $rightSchema), $table->name);
                } elseif ($key->status === ForeignKeyDiff::MISSING_LEFT && $key->right !== null) {
                    $statements[] = $this->statementFor($server, 'target', $targetDdl->dropForeignKey($table->name, $key->right, $rightSchema), $table->name);
                }
            } else {
                if ($key->status === ForeignKeyDiff::CHANGED && $key->left !== null && $key->right !== null) {
                    $statements[] = $this->statementFor($server, 'source', $sourceDdl->dropForeignKey($table->name, $key->left, $leftSchema), $table->name);
                    $statements[] = $this->statementFor($server, 'source', $sourceDdl->addForeignKey($table->name, $key->right, $leftSchema), $table->name);
                } elseif ($key->status === ForeignKeyDiff::MISSING_RIGHT && $key->left !== null) {
                    $statements[] = $this->statementFor($server, 'source', $sourceDdl->dropForeignKey($table->name, $key->left, $leftSchema), $table->name);
                } elseif ($key->status === ForeignKeyDiff::MISSING_LEFT && $key->right !== null) {
                    $statements[] = $this->statementFor($server, 'source', $sourceDdl->addForeignKey($table->name, $key->right, $leftSchema), $table->name);
                }
            }
            return;
        }

        throw new \RuntimeException('Unknown difference type: ' . $kind);
    }

    /**
     * @template T
     * @param array<T> $items
     * @return T|null
     */
    private function findByName(array $items, string $name): mixed
    {
        foreach ($items as $item) {
            if (property_exists($item, 'name') && $item->name === $name) {
                return $item;
            }
        }

        return null;
    }

    private function fixActionLabel(string $action): string
    {
        return match ($action) {
            'copy_source' => 'Copy definition to source',
            'copy_source_data' => 'Copy definition and rows to source',
            'delete_target' => 'Delete table from target',
            'copy_target' => 'Copy definition to target',
            'copy_target_data' => 'Copy definition and rows to target',
            'delete_source' => 'Delete table from source',
            'match_source' => 'Make target match source',
            'match_target' => 'Make source match target',
            default => $action,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function statementFor(ServerConnection $server, string $side, \Cobalt\Db\Ddl\DdlStatement $statement, string $table): array
    {
        return [
            'side' => $side,
            'table' => $table,
            'sql' => $statement->sql,
            'destructive' => $statement->destructive,
            'warnings' => $statement->warnings,
        ];
    }

    private function copyData(ServerConnection $server, string $from, string $to, string $fromSchema, string $toSchema, string $table): void
    {
        $source = $server->forCatalog($from);
        $target = $server->forCatalog($to);
        $sourceTable = $source->schema($from, $fromSchema)->table($table);
        $targetTable = $target->schema($to, $toSchema)->table($table);

        if ($sourceTable === null || $targetTable === null) {
            throw new \RuntimeException('Cannot copy rows for ' . $table . ': table not found.');
        }

        $columns = [];

        foreach ($targetTable->columns as $column) {
            if (!$column->generated && $sourceTable->column($column->name) !== null) {
                $columns[] = $column->name;
            }
        }

        if ($columns === []) {
            throw new \RuntimeException('Cannot copy rows for ' . $table . ': no matching columns.');
        }

        $quote = $source->driver()->quote(...);
        $columnList = implode(', ', array_map($quote, $columns));
        $tableRef = $quote($fromSchema) . '.' . $quote($table);
        $targetRef = $quote($toSchema) . '.' . $quote($table);
        $select = $source->pdo()->query('SELECT ' . $columnList . ' FROM ' . $tableRef);

        if ($select === false) {
            throw new \RuntimeException('Could not read rows from ' . $table . '.');
        }

        $insert = $target->pdo()->prepare(
            'INSERT INTO ' . $targetRef . ' (' . $columnList . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')',
        );

        $target->pdo()->beginTransaction();

        try {
            while (($row = $select->fetch(PDO::FETCH_NUM)) !== false) {
                $insert->execute($row);
            }

            $target->pdo()->commit();
        } catch (\Throwable $failed) {
            $target->pdo()->rollBack();
            throw $failed;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function resultsData(SchemaDiff $diff, string $left, string $right): array
    {
        $rightSchema = $diff->right;
        $rows = [];

        foreach ($diff->tables as $table) {
            $rows[] = $this->rowData(
                $table,
                $table->right?->name ?? '',
                $rightSchema,
                'summary',
                $left,
                $right,
            );
        }

        $lists = ['missing_in_source' => [], 'missing_in_target' => [], 'mismatched' => []];

        foreach ($diff->tables as $table) {
            if ($table->status === TableDiff::MISSING_LEFT) {
                $lists['missing_in_source'][] = $table->name;
            } elseif ($table->status === TableDiff::MISSING_RIGHT) {
                $lists['missing_in_target'][] = $table->name;
            } elseif ($table->status === TableDiff::DIFFERENT) {
                $lists['mismatched'][] = $table->name;
            }
        }

        return [
            'left' => $left,
            'right' => $right,
            'counts' => $diff->counts(),
            'totals' => [
                'source' => count($diff->left->tables),
                'target' => count($diff->right->tables),
            ],
            'lists' => $lists,
            'rows' => $rows,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rowData(TableDiff $table, string $with, Schema $rightSchema, string $view, string $left, string $right): array
    {
        $status = match ($table->status) {
            TableDiff::IDENTICAL => ['label' => 'Identical', 'tone' => 'ok'],
            TableDiff::MISSING_LEFT => ['label' => 'Missing in source', 'tone' => 'danger'],
            TableDiff::MISSING_RIGHT => ['label' => 'Missing in target', 'tone' => 'danger'],
            default => ['label' => 'Structure mismatch', 'tone' => 'warn'],
        };

        return [
            'table' => $table,
            'with' => $with,
            'view' => $view,
            'status' => $status,
            'left' => $left,
            'right' => $right,
            'target_tables' => array_map(static fn (Table $target): string => $target->name, $rightSchema->tables),
        ];
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function schemaNames(ServerConnection $server, string $left, string $right): array
    {
        return [
            $this->currentSchema($server->forCatalog($left), $left),
            $this->currentSchema($server->forCatalog($right), $right),
        ];
    }

    private function diff(ServerConnection $server, string $left, string $right): SchemaDiff
    {
        [$leftSchema, $rightSchema] = $this->schemaNames($server, $left, $right);

        return (new SchemaComparator())->compare(
            $server->forCatalog($left)->schema($left, $leftSchema),
            $server->forCatalog($right)->schema($right, $rightSchema),
        );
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
        [$leftSchemaName, $rightSchemaName] = $this->schemaNames($server, $left, $right);
        $leftSchema = $server->forCatalog($left)->schema($left, $leftSchemaName);
        $rightSchema = $server->forCatalog($right)->schema($right, $rightSchemaName);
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
                $rightSchemaName ?? $server->driver()->defaultSchema($right),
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

        [$leftSchemaName, $rightSchemaName] = $this->schemaNames($server, $left, $right);
        $diff = (new SchemaComparator())->compare(
            $server->forCatalog($left)->schema($left, $leftSchemaName),
            $server->forCatalog($right)->schema($right, $rightSchemaName),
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

        $statements = (new MigrationPlanner($server->ddl()))->statements(
            $diff,
            $selected,
            $rightSchemaName ?? $server->driver()->defaultSchema($right),
        );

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
