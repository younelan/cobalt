<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\ConnectionFailed;
use Cobalt\Db\MetadataCache;
use Cobalt\Db\ServerConnection;
use Cobalt\Db\Schema\Table;
use Cobalt\Http\Auth;
use Cobalt\Http\HttpException;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use Cobalt\View\View;

/**
 * Shared plumbing for controllers that need the logged-in server.
 */
abstract class Controller
{
    /** @var list<string>|null */
    private ?array $catalogs = null;

    public function __construct(
        protected readonly Auth $auth,
        protected readonly View $view,
        protected readonly ?MetadataCache $cache = null,
    ) {
    }

    /**
     * A live connection, a redirect to login (no session or dead credentials), or a Response.
     */
    protected function connect(Request $request): ServerConnection|Response
    {
        $credentials = $this->auth->credentials();

        if ($credentials === null) {
            return Response::redirect($request->url('/login'));
        }

        try {
            return ServerConnection::open($credentials, $this->cache);
        } catch (ConnectionFailed $failed) {
            // Credentials are no longer usable: drop them and explain on the login page.
            $this->auth->logout();

            return Response::redirect($request->url('/login') . '?error=' . rawurlencode($failed->reason));
        }
    }

    /**
     * @return array{label: string, user: string, version: string}
     */
    protected function serverInfo(ServerConnection $server): array
    {
        return [
            'label' => $server->credentials->serverLabel(),
            'user' => $server->currentUser(),
            'version' => $server->version(),
            'driver' => $server->driver()->label(),
        ];
    }

    /**
     * @return list<string>
     */
    protected function catalogs(ServerConnection $server): array
    {
        return $this->catalogs ??= $server->introspector()->catalogs();
    }

    /**
     * @param array<string, string> $params
     * @return array{0: ServerConnection, 1: string}|Response
     */
    protected function resolveDatabase(Request $request, array $params): array|Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $catalog = (string) ($params['catalog'] ?? '');

        if (!in_array($catalog, $this->catalogs($server), true)) {
            throw new HttpException(404, 'Unknown database');
        }

        // PostgreSQL needs to reconnect when browsing anything but the current database.
        return [$server->forCatalog($catalog), $catalog];
    }

    /**
     * The schema selected for a database, falling back to the engine's default. Null when the
     * engine has no separate namespaces (MySQL).
     */
    protected function currentSchema(ServerConnection $server, string $catalog): ?string
    {
        $schemas = $server->schemas($catalog);

        if ($schemas === []) {
            return null;
        }

        $stored = $_SESSION['cobalt_schema'][$catalog] ?? null;

        if (is_string($stored) && in_array($stored, $schemas, true)) {
            return $stored;
        }

        $default = $server->driver()->defaultSchema($catalog);

        return in_array($default, $schemas, true) ? $default : $schemas[0];
    }

    /**
     * @param array<string, string> $params
     * @return array{0: ServerConnection, 1: string, 2: Table, 3: ?string}|Response
     */
    protected function resolveTable(Request $request, array $params): array|Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $schemas = $server->schemas($catalog);
        $requested = $request->query['schema'] ?? null;
        $schema = is_string($requested) && in_array($requested, $schemas, true)
            ? $requested
            : $this->currentSchema($server, $catalog);

        if (is_string($schema)) {
            $_SESSION['cobalt_schema'][$catalog] = $schema;
        }

        $table = $server->schema($catalog, $schema)->table((string) ($params['table'] ?? ''));

        if ($table === null) {
            throw new HttpException(404, 'Unknown table');
        }

        return [$server, $catalog, $table, $schema];
    }

    protected function tableUrl(Request $request, string $catalog, string $table): string
    {
        return $request->url('/databases/' . rawurlencode($catalog) . '/' . rawurlencode($table));
    }
}
