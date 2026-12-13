<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\Objects\DatabaseObjects;
use Cobalt\Http\Request;
use Cobalt\Http\Response;

final class ObjectsController extends Controller
{
    public function index(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $schema = $this->currentSchema($server, $catalog);
        $objects = (new DatabaseObjects($server->pdo(), $server->driver()->key(), $schema ?? $catalog))->all();
        $base = '/databases/' . rawurlencode($catalog);

        return Response::html($this->view->render('objects/index.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'schema' => $schema ?? $catalog,
            'objects' => $objects,
            'counts' => array_map('count', $objects),
            'is_pgsql' => $server->driver()->key() === 'pgsql',
            'message' => ($request->query['msg'] ?? '') === 'changed' ? 'Object saved.' : null,
            'database_url' => $request->url($base),
            'objects_url' => $request->url($base . '/objects'),
            'preview_url' => $request->url('/databases/' . rawurlencode($catalog) . '/ddl/preview'),
            'new_urls' => [
                'view' => $request->url($base . '/objects/new/view'),
                'routine' => $request->url($base . '/objects/new/routine'),
                'trigger' => $request->url($base . '/objects/new/trigger'),
                'event' => $request->url($base . '/objects/new/event'),
            ],
            'sql_url' => $request->url('/sql?database=' . rawurlencode($catalog)),
        ]));
    }
}
