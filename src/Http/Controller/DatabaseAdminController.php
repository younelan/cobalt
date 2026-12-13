<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\Browse\BulkTableAdmin;
use Cobalt\Http\HttpException;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use PDOException;
use Throwable;

/**
 * Creating and dropping whole databases. Modest on purpose: name validation plus the driver's
 * quoting, and a confirmation page for the destructive half.
 */
final class DatabaseAdminController extends Controller
{
    public function createForm(Request $request): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        return Response::html($this->view->render('databases/new.html.twig', [
            'server' => $this->serverInfo($server),
            'back_url' => $request->url('/databases'),
        ]));
    }

    /**
     * @param array<string, string> $params
     */
    public function copyForm(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $tables = $server->schema($catalog, $this->currentSchema($server, $catalog))->tables;

        return $this->renderCopy($server, $request, $catalog, count($tables));
    }

    /**
     * @param array<string, string> $params
     */
    public function copy(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $name = trim((string) ($request->post['name'] ?? ''));
        $tables = $server->schema($catalog, $this->currentSchema($server, $catalog))->tables;
        $names = array_column($server->databases(), 'name');

        if (preg_match('/^[A-Za-z0-9_]{1,63}$/', $name) !== 1) {
            return $this->renderCopy($server, $request, $catalog, count($tables), 'Use letters, digits and underscores (max 63).', 422, $name);
        }

        if ($name === $catalog || in_array($name, $names, true)) {
            return $this->renderCopy($server, $request, $catalog, count($tables), 'A database with that name already exists.', 422, $name);
        }

        $quote = $server->driver()->quote(...);
        $created = false;

        try {
            $server->pdo()->exec('CREATE DATABASE ' . $quote($name));
            $created = true;

            $schema = $this->currentSchema($server, $catalog) ?? $catalog;
            $admin = new BulkTableAdmin($server, $schema);
            $admin->copy(
                $catalog,
                $name,
                array_map(static fn ($table): string => $table->name, $tables),
                (string) ($request->post['include_data'] ?? '') === '1',
                true,
                true,
            );
        } catch (Throwable $failed) {
            if ($created) {
                try {
                    $server->pdo()->exec('DROP DATABASE ' . $quote($name) . ($server->driver()->key() === 'pgsql' ? ' WITH (FORCE)' : ''));
                } catch (Throwable) {
                    // Best-effort cleanup; the original error is more useful.
                }
            }

            return $this->renderCopy($server, $request, $catalog, count($tables), $failed->getMessage(), 422, $name);
        }

        $this->cache?->clear();

        return Response::redirect($request->url('/databases/' . rawurlencode($name) . '?msg=database_copied'));
    }

    public function create(Request $request): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $name = trim((string) ($request->post['name'] ?? ''));

        if (preg_match('/^[A-Za-z0-9_]{1,64}$/', $name) !== 1) {
            return Response::html($this->view->render('databases/new.html.twig', [
                'server' => $this->serverInfo($server),
                'back_url' => $request->url('/databases'),
                'error' => 'The database name may contain letters, digits and underscores only.',
                'name' => $name,
            ]), 422);
        }

        try {
            $server->pdo()->exec('CREATE DATABASE ' . $server->driver()->quote($name));
        } catch (PDOException $failed) {
            return Response::html($this->view->render('databases/new.html.twig', [
                'server' => $this->serverInfo($server),
                'back_url' => $request->url('/databases'),
                'error' => $failed->getMessage(),
                'name' => $name,
            ]), 422);
        }

        $this->cache?->clear();

        return Response::redirect($request->url('/databases/' . rawurlencode($name)));
    }

    /**
     * @param array<string, string> $params
     */
    public function confirmDrop(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;

        return $this->renderDrop($server, $request, $catalog);
    }

    /**
     * @param array<string, string> $params
     */
    public function drop(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;

        if ($server->driver()->key() === 'pgsql') {
            // PostgreSQL cannot drop the database it is connected to.
            $server = $server->forCatalog('postgres');
        }

        try {
            $server->pdo()->exec('DROP DATABASE ' . $server->driver()->quote($catalog));
        } catch (PDOException $failed) {
            return $this->renderDrop($server, $request, $catalog, $failed->getMessage(), 422);
        }

        $this->cache?->clear();

        return Response::redirect($request->url('/databases'));
    }

    private function renderCopy($server, Request $request, string $catalog, int $tableCount, ?string $error = null, int $status = 200, ?string $name = null): Response
    {
        return Response::html($this->view->render('databases/copy.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'table_count' => $tableCount,
            'name' => $name ?? ($catalog . '_copy'),
            'error' => $error,
            'back_url' => $request->url('/databases/' . rawurlencode($catalog)),
            'copy_url' => $request->url('/databases/' . rawurlencode($catalog) . '/copy'),
        ]), $status);
    }

    private function renderDrop($server, Request $request, string $catalog, ?string $error = null, int $status = 200): Response
    {
        return Response::html($this->view->render('databases/drop.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'error' => $error,
            'back_url' => $request->url('/databases'),
        ]), $status);
    }
}
