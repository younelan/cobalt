<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Http\HttpException;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use PDOException;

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
