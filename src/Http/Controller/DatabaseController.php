<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\Browse\DatabaseTree;
use Cobalt\Db\ServerConnection;
use Cobalt\Http\Request;
use Cobalt\Http\Response;

final class DatabaseController extends Controller
{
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
            'tree' => (new DatabaseTree())->build($databases),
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
