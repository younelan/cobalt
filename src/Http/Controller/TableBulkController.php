<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\Browse\BulkTableAdmin;
use Cobalt\Db\ServerConnection;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use Throwable;

final class TableBulkController extends Controller
{
    /**
     * @param array<string, string> $params
     */
    public function confirm(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $state = $this->state($server, $catalog, $request);

        return $this->render($server, $catalog, $request, $state);
    }

    /**
     * @param array<string, string> $params
     */
    public function apply(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $state = $this->state($server, $catalog, $request);
        $state['confirmed'] = (string) ($request->post['confirm'] ?? '') === '1';

        if ($state['error'] !== null) {
            return $this->render($server, $catalog, $request, $state, 422);
        }

        if (!$state['confirmed']) {
            $state['error'] = 'Confirm the action before applying it.';
            return $this->render($server, $catalog, $request, $state, 422);
        }

        $schema = $this->currentSchema($server, $catalog) ?? $catalog;
        $admin = new BulkTableAdmin($server, $schema);

        try {
            match ($state['action']) {
                'empty' => $admin->empty($catalog, $state['tables']),
                'drop' => $admin->drop($catalog, $state['tables']),
                'copy' => $admin->copy(
                    $catalog,
                    $state['target'],
                    $state['tables'],
                    $state['include_data'],
                    $state['include_foreign_keys'],
                    $state['include_triggers'],
                ),
                'move' => $admin->move($catalog, $state['target'], $state['tables']),
            };
        } catch (Throwable $failed) {
            $state['error'] = $failed->getMessage();
            return $this->render($server, $catalog, $request, $state, 422);
        }

        $this->cache?->clear();
        $message = match ($state['action']) {
            'empty' => 'bulk_emptied',
            'drop' => 'bulk_dropped',
            'copy' => 'bulk_copied',
            'move' => 'bulk_moved',
        };

        return Response::redirect($request->url('/databases/' . rawurlencode($catalog) . '?msg=' . $message));
    }

    /**
     * @return array{action: string, tables: list<string>, target: string, include_data: bool, include_foreign_keys: bool, include_triggers: bool, confirmed: bool, error: ?string, targets: list<string>}
     */
    private function state(ServerConnection $server, string $catalog, Request $request): array
    {
        $action = (string) ($request->post['action'] ?? '');
        $tables = array_values(array_unique(array_filter(array_map(
            static fn (mixed $table): string => trim((string) $table),
            (array) ($request->post['tables'] ?? []),
        ))));
        $target = trim((string) ($request->post['target'] ?? ''));
        $includeData = (string) ($request->post['include_data'] ?? '') === '1';
        $includeForeignKeys = (string) ($request->post['include_foreign_keys'] ?? '1') === '1';
        $includeTriggers = (string) ($request->post['include_triggers'] ?? '1') === '1';
        $schemaName = $this->currentSchema($server, $catalog) ?? $catalog;
        $schema = $server->schema($catalog, $schemaName);
        $error = null;

        if (!in_array($action, ['empty', 'drop', 'copy', 'move'], true)) {
            $error = 'Choose an action.';
        }

        if ($tables === []) {
            $error ??= 'Select at least one table.';
        }

        foreach ($tables as $table) {
            if ($schema->table($table) === null) {
                $error = sprintf('Unknown table: %s.', $table);
                break;
            }
        }

        $targets = array_values(array_diff(array_column($server->databases(), 'name'), [$catalog]));
        sort($targets);

        if (in_array($action, ['copy', 'move'], true)) {
            if ($target === '' || !in_array($target, $targets, true)) {
                $error ??= 'Choose a target database.';
            }


        }

        return [
            'action' => $action,
            'tables' => $tables,
            'target' => $target,
            'include_data' => $includeData,
            'include_foreign_keys' => $includeForeignKeys,
            'include_triggers' => $includeTriggers,
            'confirmed' => false,
            'error' => $error,
            'targets' => $targets,
        ];
    }

    /**
     * @param array{action: string, tables: list<string>, target: string, include_data: bool, include_foreign_keys: bool, include_triggers: bool, confirmed: bool, error: ?string, targets: list<string>} $state
     */
    private function render(ServerConnection $server, string $catalog, Request $request, array $state, int $status = 200): Response
    {
        return Response::html($this->view->render('browse/table_bulk_confirm.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'state' => $state,
            'apply_url' => $request->url('/databases/' . rawurlencode($catalog) . '/tables/bulk/apply'),
            'back_url' => $request->url('/databases/' . rawurlencode($catalog)),
            'is_pgsql' => $server->driver()->key() === 'pgsql',
        ]), $status);
    }
}
