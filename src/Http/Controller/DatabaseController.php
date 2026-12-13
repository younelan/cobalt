<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\ConnectionFailed;
use Cobalt\Db\ServerConnection;
use Cobalt\Http\Auth;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use Cobalt\View\View;

final class DatabaseController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
    ) {
    }

    public function index(Request $request): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $databases = $this->databases($server);

        return Response::html($this->view->render('databases.html.twig', [
            'server' => $this->serverInfo($server),
            'databases' => $databases,
            'total' => count($databases),
        ]));
    }

    public function home(Request $request): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $databases = $this->databases($server);
        $largest = $databases;
        usort($largest, static fn (array $a, array $b): int => $b['bytes'] <=> $a['bytes']);

        return Response::html($this->view->render('home.html.twig', [
            'server' => $this->serverInfo($server),
            'total_databases' => count($databases),
            'total_tables' => array_sum(array_column($databases, 'tables')),
            'total_size' => self::bytes(array_sum(array_column($databases, 'bytes'))),
            'largest' => array_slice($largest, 0, 5),
        ]));
    }

    private function connect(Request $request): ServerConnection|Response
    {
        $credentials = $this->auth->credentials();

        if ($credentials === null) {
            return Response::redirect($request->url('/login'));
        }

        try {
            return ServerConnection::open($credentials);
        } catch (ConnectionFailed $failed) {
            // The credentials are no longer usable: drop them and explain on the login page.
            $this->auth->logout();

            return Response::redirect($request->url('/login') . '?error=' . rawurlencode($failed->reason));
        }
    }

    /**
     * @return list<array{name: string, tables: int, size: string, bytes: int}>
     */
    private function databases(ServerConnection $server): array
    {
        $databases = [];

        foreach ($server->databases() as $database) {
            $databases[] = [
                'name' => $database['name'],
                'tables' => $database['tables'],
                'size' => self::bytes($database['bytes']),
                'bytes' => $database['bytes'],
            ];
        }

        return $databases;
    }

    /**
     * @return array{label: string, user: string, version: string}
     */
    private function serverInfo(ServerConnection $server): array
    {
        return [
            'label' => $server->credentials->serverLabel(),
            'user' => $server->currentUser(),
            'version' => $server->version(),
        ];
    }

    private static function bytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '—';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) $bytes;
        $unit = 0;

        while ($value >= 1024 && $unit < count($units) - 1) {
            $value /= 1024;
            $unit++;
        }

        return ($unit === 0 ? (string) (int) $value : number_format($value, 1)) . ' ' . $units[$unit];
    }
}
