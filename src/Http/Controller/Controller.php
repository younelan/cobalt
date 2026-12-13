<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\ConnectionFailed;
use Cobalt\Db\MetadataCache;
use Cobalt\Db\ServerConnection;
use Cobalt\Http\Auth;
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
        ];
    }

    /**
     * @return list<string>
     */
    protected function catalogs(ServerConnection $server): array
    {
        return $this->catalogs ??= $server->introspector()->catalogs();
    }
}
