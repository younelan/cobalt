<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Http\Request;
use Cobalt\Http\Response;
use Cobalt\Store\Crypto;
use RuntimeException;

final class ConnectionsController extends Controller
{
    public function index(Request $request): Response
    {
        if (!$this->auth->accountMode() || $this->auth->userId() === null) {
            return Response::redirect($request->url('/login'));
        }

        return $this->render($request, []);
    }

    public function store(Request $request): Response
    {
        if (!$this->auth->accountMode() || $this->auth->userId() === null) {
            return Response::redirect($request->url('/login'));
        }

        $input = $request->post;
        $driver = (string) ($input['driver'] ?? 'mysql');
        $driver = in_array($driver, ['mysql', 'pgsql'], true) ? $driver : 'mysql';
        $name = trim((string) ($input['name'] ?? ''));
        $host = trim((string) ($input['host'] ?? ''));
        $username = trim((string) ($input['username'] ?? ''));
        $database = trim((string) ($input['database'] ?? ''));
        $port = (int) ($input['port'] ?? 0);
        $port = $port > 0 ? $port : ($driver === 'pgsql' ? 5432 : 3306);

        if ($name === '' || $host === '' || $username === '') {
            return $this->render($request, [
                'error' => 'Name, host and user are required.',
                'old' => $input,
            ], 422);
        }

        try {
            $store = $this->accountStore();
            $id = $store->addConnection($this->auth->userId(), [
                'name' => $name,
                'driver' => $driver,
                'host' => $host,
                'port' => $port,
                'username' => $username,
                'password' => $this->crypto()->encrypt((string) ($input['password'] ?? '')),
                'database' => $database === '' ? null : $database,
            ]);
        } catch (RuntimeException $failed) {
            return $this->render($request, ['error' => $failed->getMessage(), 'old' => $input], 422);
        }

        $this->auth->selectConnection($id);

        return Response::redirect($request->url('/'));
    }

    /**
     * @param array<string, string> $params
     */
    public function select(Request $request, array $params = []): Response
    {
        if ($this->auth->userId() !== null) {
            $this->auth->selectConnection((int) ($params['id'] ?? 0));
        }

        return Response::redirect($request->url('/'));
    }

    /**
     * @param array<string, string> $params
     */
    public function delete(Request $request, array $params = []): Response
    {
        $userId = $this->auth->userId();

        if ($userId !== null) {
            $id = (int) ($params['id'] ?? 0);
            $this->accountStore()->deleteConnection($userId, $id);

            if ($this->auth->selectedConnectionId() === $id) {
                $this->auth->clearConnection();
            }
        }

        return Response::redirect($request->url('/connections'));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function render(Request $request, array $data, int $status = 200): Response
    {
        return Response::html($this->view->render('connections/index.html.twig', [
            'username' => $this->auth->username(),
            'connections' => $this->auth->connections(),
            'selected' => $this->auth->selectedConnectionId(),
            'error' => $data['error'] ?? null,
            'old' => $data['old'] ?? [],
        ]), $status);
    }

    private function accountStore(): \Cobalt\Store\AccountStore
    {
        $store = $this->auth->accountStore();

        if ($store === null) {
            throw new RuntimeException('Account storage is not configured.');
        }

        return $store;
    }

    private function crypto(): Crypto
    {
        $crypto = $this->auth->crypto();

        if ($crypto === null) {
            throw new RuntimeException('No application key. Run: php bin/cobalt key:generate');
        }

        return $crypto;
    }
}
