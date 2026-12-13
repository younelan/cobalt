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
            'database_url' => $request->url($base),
            'sql_url' => $request->url('/sql?database=' . rawurlencode($catalog)),
        ]));
    }
}
