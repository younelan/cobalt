<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\Schema\Table;
use Cobalt\Db\ServerConnection;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use PDOException;

final class TableAdminController extends Controller
{
    public function renameForm(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;

        return $this->renderAction($server, $request, $catalog, $table, 'rename');
    }

    public function rename(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $newName = trim((string) ($request->post['new_name'] ?? ''));

        if (preg_match('/^[A-Za-z0-9_.-]{1,63}$/', $newName) !== 1) {
            return $this->renderAction($server, $request, $catalog, $table, 'rename', 'Use letters, digits, underscore, dash or dot (max 63).', 422);
        }

        $driver = $server->driver();

        try {
            if ($driver->key() === 'pgsql') {
                $server->pdo()->exec(sprintf(
                    'ALTER TABLE %s.%s RENAME TO %s',
                    $driver->quote($table->schema),
                    $driver->quote($table->name),
                    $driver->quote($newName),
                ));
            } else {
                $server->pdo()->exec(sprintf(
                    'RENAME TABLE %s.%s TO %s.%s',
                    $driver->quote($table->schema),
                    $driver->quote($table->name),
                    $driver->quote($table->schema),
                    $driver->quote($newName),
                ));
            }
        } catch (PDOException $failed) {
            return $this->renderAction($server, $request, $catalog, $table, 'rename', $failed->getMessage(), 422);
        }

        $this->cache?->clear();

        return Response::redirect(
            $request->url('/databases/' . rawurlencode($catalog) . '/' . rawurlencode($newName) . '/structure?msg=renamed'),
        );
    }

    public function truncateForm(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;

        return $this->renderAction($server, $request, $catalog, $table, 'truncate');
    }

    public function truncate(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $driver = $server->driver();
        $qualified = $driver->quote($table->schema) . '.' . $driver->quote($table->name);

        try {
            $server->pdo()->exec('TRUNCATE TABLE ' . $qualified . ($driver->key() === 'pgsql' ? ' RESTART IDENTITY' : ''));
        } catch (PDOException $failed) {
            return $this->renderAction($server, $request, $catalog, $table, 'truncate', $failed->getMessage(), 422);
        }

        $this->cache?->clear();

        return Response::redirect($request->url('/databases/' . rawurlencode($catalog) . '/' . rawurlencode($table->name) . '/structure?msg=truncated'));
    }

    public function dropForm(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;

        return $this->renderAction($server, $request, $catalog, $table, 'drop');
    }

    public function drop(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $driver = $server->driver();

        try {
            $server->pdo()->exec('DROP TABLE ' . $driver->quote($table->schema) . '.' . $driver->quote($table->name));
        } catch (PDOException $failed) {
            return $this->renderAction($server, $request, $catalog, $table, 'drop', $failed->getMessage(), 422);
        }

        $this->cache?->clear();

        return Response::redirect($request->url('/databases/' . rawurlencode($catalog) . '?msg=table_dropped'));
    }

    public function maintain(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $driver = $server->driver();
        $action = (string) ($request->post['action'] ?? 'optimize');
        $qualified = $driver->quote($table->schema) . '.' . $driver->quote($table->name);

        $sql = match (true) {
            $driver->key() === 'pgsql' && $action === 'analyze' => 'ANALYZE ' . $qualified,
            $driver->key() === 'pgsql' => 'VACUUM ANALYZE ' . $qualified,
            $action === 'analyze' => 'ANALYZE TABLE ' . $qualified,
            $action === 'check' => 'CHECK TABLE ' . $qualified,
            default => 'OPTIMIZE TABLE ' . $qualified,
        };

        try {
            $server->pdo()->exec($sql);
        } catch (PDOException $failed) {
            return Response::redirect(
                $request->url('/databases/' . rawurlencode($catalog) . '/' . rawurlencode($table->name) . '/structure')
                . '?msg=maintenance_failed&detail=' . rawurlencode($failed->getMessage()),
            );
        }

        return Response::redirect(
            $request->url('/databases/' . rawurlencode($catalog) . '/' . rawurlencode($table->name) . '/structure?msg=maintained'),
        );
    }

    private function renderAction(
        ServerConnection $server,
        Request $request,
        string $catalog,
        Table $table,
        string $mode,
        ?string $error = null,
        int $status = 200,
    ): Response {
        $base = $request->url('/databases/' . rawurlencode($catalog) . '/' . rawurlencode($table->name));

        return Response::html($this->view->render('browse/table_action.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'table' => $table,
            'mode' => $mode,
            'error' => $error,
            'action_url' => $base . '/' . $mode,
            'cancel_url' => $base . '/structure',
        ]), $status);
    }
}
