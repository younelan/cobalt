<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\ServerConnection;
use Cobalt\Http\HttpException;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use Throwable;

/**
 * Accounts and grants: MySQL user@host accounts, PostgreSQL roles. SQL is built by the driver's
 * UserAdmin; this controller validates input and renders.
 */
final class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        return $this->renderIndex($server, $request);
    }

    public function show(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $name = (string) ($params['name'] ?? '');

        return $this->renderShow($server, $request, $name, $this->host($request));
    }

    public function create(Request $request): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $name = trim((string) ($request->post['name'] ?? ''));
        $password = (string) ($request->post['password'] ?? '');
        $host = $server->driver()->key() === 'pgsql' ? null : $this->validHost($request->post['host'] ?? '%');

        if (!$this->validName($name)) {
            return $this->renderIndex($server, $request, 'Use letters, digits, dot, dash or underscore (max 63).', 422);
        }

        if ($host === null && $server->driver()->key() !== 'pgsql') {
            return $this->renderIndex($server, $request, 'Invalid host.', 422);
        }

        try {
            $server->userAdmin()->create($name, $host, $password);
        } catch (Throwable $failed) {
            return $this->renderIndex($server, $request, $failed->getMessage(), 422);
        }

        return Response::redirect($request->url($this->withMessage($this->showUrl($request, $name, $host), 'created')));
    }

    public function confirmDrop(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $name = (string) ($params['name'] ?? '');

        return Response::html($this->view->render('users/drop.html.twig', [
            'server' => $this->serverInfo($server),
            'name' => $name,
            'label' => $server->userAdmin()->label($name, $this->host($request)),
            'users_url' => $request->url('/users'),
        ]));
    }

    public function drop(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $name = (string) ($params['name'] ?? '');

        try {
            $server->userAdmin()->drop($name, $this->host($request));
        } catch (Throwable $failed) {
            return Response::html($this->view->render('users/drop.html.twig', [
                'server' => $this->serverInfo($server),
                'name' => $name,
                'label' => $server->userAdmin()->label($name, $this->host($request)),
                'error' => $failed->getMessage(),
                'users_url' => $request->url('/users'),
            ]), 422);
        }

        return Response::redirect($request->url('/users?msg=deleted'));
    }

    public function grants(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $name = (string) ($params['name'] ?? '');
        $host = $this->host($request);
        $admin = $server->userAdmin();
        $action = (string) ($request->post['action'] ?? '');
        $scope = (string) ($request->post['scope'] ?? '');
        $database = trim((string) ($request->post['database'] ?? ''));
        $privileges = array_values(array_filter(
            array_map(static fn (mixed $value): string => is_string($value) ? trim($value) : '', (array) ($request->post['privileges'] ?? [])),
        ));

        try {
            if ($scope === 'server') {
                $action === 'revoke'
                    ? $admin->revokeServer($name, $host, $privileges)
                    : $admin->grantServer($name, $host, $privileges);
            } elseif ($scope === 'database') {
                if ($database === '') {
                    throw new \RuntimeException('Choose a database.');
                }

                $action === 'revoke'
                    ? $admin->revokeDatabase($name, $host, $database, $privileges)
                    : $admin->grantDatabase($name, $host, $database, $privileges);
            } else {
                throw new \RuntimeException('Unknown grant scope.');
            }
        } catch (Throwable $failed) {
            return $this->renderShow($server, $request, $name, $host, $failed->getMessage(), 422);
        }

        return Response::redirect($request->url($this->withMessage($this->showUrl($request, $name, $host), 'granted')));
    }

    public function attributes(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $name = (string) ($params['name'] ?? '');

        try {
            $server->userAdmin()->setAttributes($name, null, [
                'LOGIN' => isset($request->post['LOGIN']),
                'SUPERUSER' => isset($request->post['SUPERUSER']),
                'CREATEDB' => isset($request->post['CREATEDB']),
                'CREATEROLE' => isset($request->post['CREATEROLE']),
            ]);
        } catch (Throwable $failed) {
            return $this->renderShow($server, $request, $name, null, $failed->getMessage(), 422);
        }

        return Response::redirect($request->url($this->withMessage($this->showUrl($request, $name, null), 'attributes')));
    }

    private function renderIndex(ServerConnection $server, Request $request, ?string $error = null, int $status = 200): Response
    {
        return Response::html($this->view->render('users/index.html.twig', [
            'server' => $this->serverInfo($server),
            'is_pgsql' => $server->driver()->key() === 'pgsql',
            'users' => $server->userAdmin()->users(),
            'error' => $error,
            'message' => $this->message($request),
        ]), $status);
    }

    private function renderShow(ServerConnection $server, Request $request, string $name, ?string $host, ?string $error = null, int $status = 200): Response
    {
        $admin = $server->userAdmin();
        $user = null;

        foreach ($admin->users() as $candidate) {
            if ($candidate['name'] === $name && ($host === null || $candidate['host'] === $host)) {
                $user = $candidate;
                break;
            }
        }

        if ($user === null) {
            throw new HttpException(404, 'Unknown user');
        }

        return Response::html($this->view->render('users/show.html.twig', [
            'server' => $this->serverInfo($server),
            'is_pgsql' => $server->driver()->key() === 'pgsql',
            'name' => $name,
            'host' => $user['host'],
            'label' => $admin->label($name, $user['host']),
            'user' => $user,
            'grants' => $admin->grants($name, $user['host']),
            'attributes' => $admin->attributes($name, $user['host']),
            'server_privileges' => $admin->serverPrivileges(),
            'database_privileges' => $admin->databasePrivileges(),
            'matrix' => $admin->databaseMatrix($name, $user['host']),
            'catalogs' => $this->catalogs($server),
            'error' => $error,
            'message' => $this->message($request),
            'users_url' => $request->url('/users'),
            'self_url' => $this->showUrl($request, $name, $user['host']),
        ]), $status);
    }

    private function withMessage(string $url, string $message): string
    {
        return $url . (str_contains($url, '?') ? '&' : '?') . 'msg=' . $message;
    }

    private function showUrl(Request $request, string $name, ?string $host): string
    {
        $url = '/users/' . rawurlencode($name);

        return $host !== null ? $url . '?host=' . rawurlencode($host) : $url;
    }

    private function host(Request $request): ?string
    {
        $host = $request->query['host'] ?? $request->post['host'] ?? null;

        return is_string($host) && $host !== '' ? $host : null;
    }

    private function validName(string $name): bool
    {
        return preg_match('/^[A-Za-z0-9_.-]{1,63}$/', $name) === 1;
    }

    private function validHost(mixed $host): ?string
    {
        $host = trim((string) $host);

        if ($host === '') {
            $host = '%';
        }

        return preg_match('/^[A-Za-z0-9_.:%-]{1,255}$/', $host) === 1 ? $host : null;
    }

    private function message(Request $request): ?string
    {
        return match ((string) ($request->query['msg'] ?? '')) {
            'created' => 'User created.',
            'deleted' => 'User deleted.',
            'granted' => 'Privileges updated.',
            'attributes' => 'Role attributes updated.',
            default => null,
        };
    }
}
