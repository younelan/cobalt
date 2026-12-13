<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\ServerConnection;
use Cobalt\Db\Users\AccountPrivileges;
use Cobalt\Db\Users\PrivilegeTarget;
use Cobalt\Db\Users\UserAdmin;
use Cobalt\Http\HttpException;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use Throwable;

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

        return $this->renderShow(
            $server,
            $request,
            (string) ($params['name'] ?? ''),
            $this->host($request),
            (string) ($request->query['db'] ?? ''),
        );
    }

    public function create(Request $request): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $name = trim((string) ($request->post['name'] ?? ''));
        $password = (string) ($request->post['password'] ?? '');
        $isPg = $server->driver()->key() === 'pgsql';
        $host = $isPg ? null : $this->validHost($request->post['host'] ?? '%');

        if (!$this->validName($name)) {
            return $this->renderIndex($server, $request, 'Use letters, digits, dot, dash or underscore (max 63).', 422);
        }

        if (!$isPg && $host === null) {
            return $this->renderIndex($server, $request, 'Invalid host.', 422);
        }

        try {
            $admin = $server->userAdmin();

            if (isset($request->post['as_role'])) {
                $admin->createRole($name, $host);
            } else {
                $admin->create($name, $host, $password);
            }

            $wanted = array_map('strval', (array) ($request->post['global'] ?? []));

            foreach (array_intersect($admin->globalPrivileges(), $wanted) as $privilege) {
                $admin->grant($name, $host, PrivilegeTarget::global(), $privilege);
            }

            if (!$isPg && isset($request->post['create_database'])) {
                $database = trim((string) ($request->post['database_name'] ?? ''));

                if ($database === '') {
                    $database = $name;
                }

                if (preg_match('/^[A-Za-z0-9_]{1,64}$/', $database) !== 1) {
                    throw new \RuntimeException('The database name may contain letters, digits and underscores only.');
                }

                $server->pdo()->exec('CREATE DATABASE ' . $server->driver()->quote($database));

                foreach ($admin->databasePrivileges() as $privilege) {
                    $admin->grant($name, $host, PrivilegeTarget::database($database), $privilege);
                }
            }
        } catch (Throwable $failed) {
            return $this->renderIndex($server, $request, $failed->getMessage(), 422);
        }

        return Response::redirect($request->url($this->withMessage($this->showUrl($name, $host), 'created')));
    }

    public function rename(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $name = (string) ($params['name'] ?? '');
        $host = $this->host($request);
        $context = (string) ($request->post['context'] ?? '');
        $newName = trim((string) ($request->post['new_name'] ?? ''));
        $isPg = $server->driver()->key() === 'pgsql';
        $newHost = $isPg ? null : $this->validHost($request->post['new_host'] ?? $host);

        if (!$this->validName($newName)) {
            return $this->renderShow($server, $request, $name, $host, $context, 'Choose a valid new name.', 422);
        }

        if (!$isPg && $newHost === null) {
            return $this->renderShow($server, $request, $name, $host, $context, 'Choose a valid new host.', 422);
        }

        try {
            $server->userAdmin()->rename($name, $host, $newName, $newHost);
        } catch (Throwable $failed) {
            return $this->renderShow($server, $request, $name, $host, $context, $failed->getMessage(), 422);
        }

        return Response::redirect($request->url($this->withMessage($this->showUrl($newName, $newHost, $context), 'renamed')));
    }

    public function settings(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $name = (string) ($params['name'] ?? '');
        $host = $this->host($request);
        $context = (string) ($request->post['context'] ?? '');
        $parameter = trim((string) ($request->post['parameter'] ?? ''));
        $value = (string) ($request->post['value'] ?? '');

        if (preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $parameter) !== 1) {
            return $this->renderShow($server, $request, $name, $host, $context, 'Choose a valid parameter name.', 422);
        }

        try {
            if (($request->post['action'] ?? '') === 'reset') {
                $server->userAdmin()->resetSetting($name, $host, $parameter);
            } else {
                $server->userAdmin()->setSetting($name, $host, $parameter, $value);
            }
        } catch (Throwable $failed) {
            return $this->renderShow($server, $request, $name, $host, $context, $failed->getMessage(), 422);
        }

        return Response::redirect($request->url($this->withMessage($this->showUrl($name, $host, $context), 'settings')));
    }

    public function defaults(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $name = (string) ($params['name'] ?? '');
        $host = $this->host($request);
        $context = (string) ($request->post['context'] ?? '');
        $schema = trim((string) ($request->post['schema'] ?? ''));
        $object = (string) ($request->post['object'] ?? '');
        $grantee = (string) ($request->post['grantee'] ?? '');
        $privileges = array_map('strval', (array) ($request->post['privileges'] ?? []));

        if ($grantee === '') {
            return $this->renderShow($server, $request, $name, $host, $context, 'Choose a grantee.', 422);
        }

        try {
            foreach ($privileges as $privilege) {
                if (($request->post['action'] ?? '') === 'revoke') {
                    $server->userAdmin()->revokeDefault($name, $host, $schema === '' ? null : $schema, $object, $grantee, $privilege);
                } else {
                    $server->userAdmin()->grantDefault($name, $host, $schema === '' ? null : $schema, $object, $grantee, $privilege);
                }
            }
        } catch (Throwable $failed) {
            return $this->renderShow($server, $request, $name, $host, $context, $failed->getMessage(), 422);
        }

        return Response::redirect($request->url($this->withMessage($this->showUrl($name, $host, $context), 'defaults')));
    }

    public function privileges(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $name = (string) ($params['name'] ?? '');
        $host = $this->host($request);
        $scope = (string) ($request->post['scope'] ?? '');
        $context = (string) ($request->post['context'] ?? '');
        [$adminServer, $admin] = $this->adminFor($server, $context);

        try {
            $user = $this->findUser($admin, $name, $host);
            $host = $user['host'];
            $current = $admin->privileges($name, $host, $context !== '' ? $context : null);

            match ($scope) {
                'global' => $this->saveGlobal($admin, $name, $host, $current, $request->post),
                'database' => $this->saveDatabases($admin, $name, $host, $current, $request->post),
                'schema' => $this->saveSchemas($admin, $name, $host, $current, $request->post),
                'table' => $this->saveTables($admin, $name, $host, $current, $request->post),
                'column' => $this->saveColumn($admin, $name, $host, $current, $request->post),
                'column-new' => $this->grantNewColumn($admin, $name, $host, $request->post),
                default => throw new \RuntimeException('Unknown privilege scope.'),
            };
        } catch (Throwable $failed) {
            return $this->renderShow($server, $request, $name, $host, $context, $failed->getMessage(), 422);
        }

        return Response::redirect($request->url($this->withMessage($this->showUrl($name, $host, $context), 'privileges')));
    }

    public function account(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $name = (string) ($params['name'] ?? '');
        $host = $this->host($request);
        $context = (string) ($request->post['context'] ?? '');

        try {
            $server->userAdmin()->updateAccount($name, $host, $this->accountSettings($request->post, $server));
        } catch (Throwable $failed) {
            return $this->renderShow($server, $request, $name, $host, $context, $failed->getMessage(), 422);
        }

        return Response::redirect($request->url($this->withMessage($this->showUrl($name, $host, $context), 'account')));
    }

    public function password(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $name = (string) ($params['name'] ?? '');
        $host = $this->host($request);
        $context = (string) ($request->post['context'] ?? '');
        $password = (string) ($request->post['password'] ?? '');
        $repeat = (string) ($request->post['password_repeat'] ?? '');

        if ($password !== $repeat) {
            return $this->renderShow($server, $request, $name, $host, $context, 'The passwords do not match.', 422);
        }

        try {
            $server->userAdmin()->changePassword($name, $host, $password);
        } catch (Throwable $failed) {
            return $this->renderShow($server, $request, $name, $host, $context, $failed->getMessage(), 422);
        }

        return Response::redirect($request->url($this->withMessage($this->showUrl($name, $host, $context), 'password')));
    }

    public function roles(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $name = (string) ($params['name'] ?? '');
        $host = $this->host($request);
        $context = (string) ($request->post['context'] ?? '');
        $role = trim((string) ($request->post['role'] ?? ''));
        $admin = $server->userAdmin();

        try {
            if ($role === '') {
                throw new \RuntimeException('Choose a role.');
            }

            $action = (string) ($request->post['action'] ?? 'grant');

            match ($action) {
                'revoke' => $admin->revokeRole($name, $host, $role),
                'revoke-admin' => $admin->revokeRoleAdmin($name, $host, $role),
                'default' => $admin->setDefaultRole($name, $host, $role),
                'default-none' => $admin->setDefaultRole($name, $host, null),
                default => $admin->grantRole($name, $host, $role, isset($request->post['admin'])),
            };
        } catch (Throwable $failed) {
            return $this->renderShow($server, $request, $name, $host, $context, $failed->getMessage(), 422);
        }

        return Response::redirect($request->url($this->withMessage($this->showUrl($name, $host, $context), 'roles')));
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
        $host = $this->host($request);

        try {
            if ($server->driver()->key() === 'pgsql') {
                // Grants live in each database; clear them everywhere so DROP ROLE can succeed.
                foreach ($server->userAdmin()->databases() as $database) {
                    try {
                        $server->forCatalog($database)->userAdmin()->revokeAll($name, $host);
                    } catch (Throwable) {
                        // A database we cannot open may still hold grants; DROP ROLE reports it.
                    }
                }
            }

            $server->userAdmin()->drop($name, $host);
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

    /**
     * @param array<string, mixed> $post
     */
    private function saveGlobal(UserAdmin $admin, string $name, ?string $host, AccountPrivileges $current, array $post): void
    {
        $preset = (string) ($post['preset'] ?? '');
        $wanted = match ($preset) {
            'all' => $admin->globalPrivileges(),
            'none' => [],
            default => array_map('strval', (array) ($post['global'] ?? [])),
        };

        $this->applyDiff(
            $admin,
            $name,
            $host,
            PrivilegeTarget::global(),
            $wanted,
            $current->global,
            $admin->globalPrivileges(),
        );
    }

    /**
     * @param array<string, mixed> $post
     */
    private function saveDatabases(UserAdmin $admin, string $name, ?string $host, AccountPrivileges $current, array $post): void
    {
        foreach ((array) ($post['databases'] ?? []) as $database => $privileges) {
            $this->applyDiff(
                $admin,
                $name,
                $host,
                PrivilegeTarget::database((string) $database),
                array_map('strval', (array) $privileges),
                $current->databasePrivileges((string) $database),
                $admin->databasePrivileges(),
            );
        }
    }

    /**
     * @param array<string, mixed> $post
     */
    private function saveSchemas(UserAdmin $admin, string $name, ?string $host, AccountPrivileges $current, array $post): void
    {
        foreach ((array) ($post['schemas'] ?? []) as $schema => $privileges) {
            $this->applyDiff(
                $admin,
                $name,
                $host,
                PrivilegeTarget::schema((string) $schema),
                array_map('strval', (array) $privileges),
                $current->schemaPrivileges((string) $schema),
                $admin->schemaPrivileges(),
            );
        }
    }

    /**
     * @param array<string, mixed> $post
     */
    private function saveTables(UserAdmin $admin, string $name, ?string $host, AccountPrivileges $current, array $post): void
    {
        foreach ((array) ($post['tables'] ?? []) as $database => $schemas) {
            foreach ((array) $schemas as $schemaKey => $tables) {
                $schema = $schemaKey === '_' ? null : (string) $schemaKey;

                foreach ((array) $tables as $table => $privileges) {
                    $this->applyDiff(
                        $admin,
                        $name,
                        $host,
                        PrivilegeTarget::table((string) $database, $schema, (string) $table),
                        array_map('strval', (array) $privileges),
                        $current->tablePrivileges((string) $database, $schema, (string) $table),
                        $admin->tablePrivileges(),
                    );
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $post
     */
    private function saveColumn(UserAdmin $admin, string $name, ?string $host, AccountPrivileges $current, array $post): void
    {
        $database = (string) ($post['database'] ?? '');
        $schema = ($post['schema'] ?? '') === '' ? null : (string) $post['schema'];
        $table = (string) ($post['table'] ?? '');
        $column = (string) ($post['column'] ?? '');
        $wanted = array_map('strval', (array) ($post['privileges'] ?? []));
        $existing = [];

        foreach ($current->columns as $entry) {
            if ($entry['database'] === $database && $entry['schema'] === $schema && $entry['table'] === $table && $entry['column'] === $column) {
                $existing = $entry['privileges'];
            }
        }

        $this->applyDiff(
            $admin,
            $name,
            $host,
            PrivilegeTarget::column($database, $schema, $table, $column),
            $wanted,
            $existing,
            $admin->columnPrivileges(),
        );
    }

    /**
     * @param array<string, mixed> $post
     */
    private function grantNewColumn(UserAdmin $admin, string $name, ?string $host, array $post): void
    {
        $database = (string) ($post['database'] ?? '');
        $schema = ($post['schema'] ?? '') === '' ? null : (string) $post['schema'];
        $table = (string) ($post['table'] ?? '');
        $column = (string) ($post['column'] ?? '');

        foreach (array_map('strval', (array) ($post['privileges'] ?? [])) as $privilege) {
            $admin->grant($name, $host, PrivilegeTarget::column($database, $schema, $table, $column), $privilege);
        }
    }

    /**
     * @param array<string, bool> $current
     * @param list<string> $allowed
     * @param list<string> $wanted
     */
    private function applyDiff(UserAdmin $admin, string $name, ?string $host, PrivilegeTarget $target, array $wanted, array $current, array $allowed): void
    {
        $wanted = array_values(array_intersect(array_unique($wanted), $allowed));

        foreach ($allowed as $privilege) {
            $held = (bool) ($current[$privilege] ?? false);
            $want = in_array($privilege, $wanted, true);

            if ($want && !$held) {
                $admin->grant($name, $host, $target, $privilege);
            } elseif (!$want && $held) {
                $admin->revoke($name, $host, $target, $privilege);
            }
        }
    }

    /**
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function accountSettings(array $post, ServerConnection $server): array
    {
        if ($server->driver()->key() === 'pgsql') {
            return [
                'login' => isset($post['login']),
                'superuser' => isset($post['superuser']),
                'createdb' => isset($post['createdb']),
                'createrole' => isset($post['createrole']),
                'inherit' => isset($post['inherit']),
                'replication' => isset($post['replication']),
                'bypassrls' => isset($post['bypassrls']),
                'connlimit' => (int) ($post['connlimit'] ?? -1),
                'valid_until' => (string) ($post['valid_until'] ?? ''),
            ];
        }

        return [
            'locked' => isset($post['locked']),
            'password_expire' => (string) ($post['password_expire'] ?? 'default'),
            'max_queries' => (int) ($post['max_queries'] ?? 0),
            'max_updates' => (int) ($post['max_updates'] ?? 0),
            'max_connections' => (int) ($post['max_connections'] ?? 0),
            'max_user_connections' => (int) ($post['max_user_connections'] ?? 0),
            'ssl_mode' => (string) ($post['ssl_mode'] ?? 'none'),
            'ssl_cipher' => (string) ($post['ssl_cipher'] ?? ''),
            'ssl_issuer' => (string) ($post['ssl_issuer'] ?? ''),
            'ssl_subject' => (string) ($post['ssl_subject'] ?? ''),
        ];
    }

    private function renderIndex(ServerConnection $server, Request $request, ?string $error = null, int $status = 200): Response
    {
        return Response::html($this->view->render('users/index.html.twig', [
            'server' => $this->serverInfo($server),
            'is_pgsql' => $server->driver()->key() === 'pgsql',
            'users' => $server->userAdmin()->users(),
            'global_privileges' => $server->userAdmin()->globalPrivileges(),
            'error' => $error,
            'message' => $this->message($request),
        ]), $status);
    }

    private function renderShow(ServerConnection $server, Request $request, string $name, ?string $host, string $context, ?string $error = null, int $status = 200): Response
    {
        [$adminServer, $admin] = $this->adminFor($server, $context);
        $user = $this->findUser($admin, $name, $host);
        $host = $user['host'];
        $databases = $admin->databases();
        $selected = $context !== '' && in_array($context, $databases, true)
            ? $context
            : ($adminServer->credentials->database ?? ($databases[0] ?? ''));
        $privileges = $admin->privileges($name, $host, $selected !== '' ? $selected : null);
        $allRoles = array_values(array_filter(
            array_map(static fn (array $account): string => $account['name'], $admin->users()),
            static fn (string $role): bool => $role !== $name,
        ));

        return Response::html($this->view->render('users/show.html.twig', [
            'server' => $this->serverInfo($adminServer),
            'is_pgsql' => $server->driver()->key() === 'pgsql',
            'name' => $name,
            'host' => $host,
            'label' => $admin->label($name, $host),
            'user' => $user,
            'account' => $admin->accountInfo($name, $host),
            'global_privileges' => $admin->globalPrivileges(),
            'global_matrix' => $privileges->global,
            'database_privileges' => $admin->databasePrivileges(),
            'db_matrix' => $privileges->databases,
            'schema_privileges' => $admin->schemaPrivileges(),
            'schema_matrix' => $privileges->schemas,
            'table_privileges' => $admin->tablePrivileges(),
            'tables' => $privileges->tables,
            'column_privileges' => $admin->columnPrivileges(),
            'columns' => $privileges->columns,
            'roles' => $privileges->roles,
            'owned' => $admin->ownedObjects($name, $host),
            'settings' => $admin->settings($name, $host),
            'default_privileges' => $admin->defaultPrivileges($name, $host),
            'default_objects' => ['TABLES', 'SEQUENCES', 'FUNCTIONS', 'ROUTINES', 'TYPES', 'SCHEMAS'],
            'default_grantees' => array_merge(['PUBLIC'], array_map(
                static fn (array $account): string => $account['name'],
                $admin->users(),
            )),
            'all_roles' => $allRoles,
            'databases' => $databases,
            'selected_db' => $selected,
            'context' => $selected,
            'error' => $error,
            'message' => $this->message($request),
            'users_url' => $request->url('/users'),
            'self_url' => $this->showUrl($name, $host, $selected),
            'context_url' => $request->url($this->showUrl($name, $host)),
        ]), $status);
    }

    /**
     * @return array{0: ServerConnection, 1: UserAdmin}
     */
    private function adminFor(ServerConnection $server, string $database): array
    {
        if ($server->driver()->key() === 'pgsql' && $database !== '' && $database !== ($server->credentials->database ?? '')) {
            $server = $server->forCatalog($database);
        }

        return [$server, $server->userAdmin()];
    }

    /**
     * @return array{name: string, host: ?string, attributes: array<string, bool>}
     */
    private function findUser(UserAdmin $admin, string $name, ?string $host): array
    {
        foreach ($admin->users() as $candidate) {
            if ($candidate['name'] === $name && ($host === null || $candidate['host'] === $host)) {
                return $candidate;
            }
        }

        throw new HttpException(404, 'Unknown user');
    }

    private function showUrl(string $name, ?string $host, string $database = ''): string
    {
        $query = [];

        if ($host !== null) {
            $query['host'] = $host;
        }

        if ($database !== '') {
            $query['db'] = $database;
        }

        return '/users/' . rawurlencode($name) . ($query !== [] ? '?' . http_build_query($query) : '');
    }

    private function withMessage(string $url, string $message): string
    {
        return $url . (str_contains($url, '?') ? '&' : '?') . 'msg=' . $message;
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
            'privileges' => 'Privileges updated.',
            'account' => 'Account settings updated.',
            'password' => 'Password changed.',
            'roles' => 'Role membership updated.',
            'settings' => 'Role settings updated.',
            'defaults' => 'Default privileges updated.',
            'renamed' => 'Account renamed.',
            default => null,
        };
    }
}
