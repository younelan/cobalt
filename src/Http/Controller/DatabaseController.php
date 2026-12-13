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
        $credentials = $this->auth->credentials();

        if ($credentials === null) {
            return Response::redirect($request->url('/login'));
        }

        try {
            $server = ServerConnection::open($credentials);
        } catch (ConnectionFailed $failed) {
            // The credentials are no longer usable: drop them and explain on the login page.
            $this->auth->logout();

            return Response::redirect($request->url('/login') . '?error=' . rawurlencode($failed->reason));
        }

        $databases = [];

        foreach ($server->databases() as $database) {
            $databases[] = [
                'name' => $database['name'],
                'tables' => $database['tables'],
                'size' => self::bytes($database['bytes']),
            ];
        }

        return Response::html($this->view->render('databases.html.twig', [
            'server' => [
                'label' => $credentials->serverLabel(),
                'user' => $server->currentUser(),
                'version' => $server->version(),
            ],
            'databases' => $databases,
            'total' => count($databases),
        ]));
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
