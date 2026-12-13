<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\Objects\DatabaseObjects;
use Cobalt\Http\HttpException;
use Cobalt\Http\Request;
use Cobalt\Http\Response;

final class ObjectEditorController extends Controller
{
    public function form(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $type = strtolower((string) ($params['type'] ?? 'view'));

        if (!in_array($type, ['view', 'routine', 'trigger', 'event'], true)) {
            throw new HttpException(404, 'Unknown object type');
        }

        $name = (string) ($params['name'] ?? '');

        if ($name !== '' && preg_match('/^[A-Za-z0-9_]{1,64}$/', $name) !== 1) {
            throw new HttpException(404, 'Unknown object');
        }

        $schema = $this->currentSchema($server, $catalog) ?? $server->driver()->defaultSchema($catalog);
        $objects = new DatabaseObjects($server->pdo(), $server->driver()->key(), $schema);
        $definition = $name !== '' ? $objects->definition($type, $name, (string) ($request->query['routine_type'] ?? '')) : null;

        if ($name !== '' && $definition === null) {
            throw new HttpException(404, 'Unknown object');
        }

        $name = $name !== '' ? $name : 'new_' . $type;
        $existing = $definition !== null;
        $routineType = $definition['routine_type'] ?? (($type === 'routine') ? 'PROCEDURE' : '');
        $table = $definition['table'] ?? '';
        $sql = $definition['sql'] ?? $objects->skeleton($type, $name, $table);
        $base = '/databases/' . rawurlencode($catalog);

        return Response::html($this->view->render('objects/form.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'type' => $type,
            'name' => $name,
            'existing' => $existing,
            'definition' => $sql,
            'table' => $table,
            'routine_type' => $routineType,
            'is_pgsql' => $server->driver()->key() === 'pgsql',
            'preview_url' => $request->url($base . '/ddl/preview'),
            'back_url' => $request->url($base . '/objects'),
        ]));
    }
}
