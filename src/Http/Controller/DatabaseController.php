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
        $names = array_column($databases, 'name');
        $favorites = array_values(array_intersect((array) ($_SESSION['cobalt_favorite_databases'] ?? []), $names));
        $recent = array_values(array_intersect((array) ($_SESSION['cobalt_recent_databases'] ?? []), $names));
        $favoriteMap = array_fill_keys($favorites, true);

        return Response::html($this->view->render('databases.html.twig', [
            'server' => $this->serverInfo($server),
            'databases' => $databases,
            'tree' => (new DatabaseTree())->build($databases),
            'favorites' => $favoriteMap,
            'favorite_names' => $favorites,
            'recent_names' => $recent,
            'favorite_url' => $request->url('/databases/favorite'),
            'current_url' => $request->url('/databases'),
            'total' => count($databases),
        ]));
    }

    public function toggleFavorite(Request $request): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $name = (string) ($request->post['name'] ?? '');
        $names = array_column($this->databases($server), 'name');
        $favorites = (array) ($_SESSION['cobalt_favorite_databases'] ?? []);

        if (in_array($name, $names, true)) {
            if (in_array($name, $favorites, true)) {
                $favorites = array_values(array_filter($favorites, static fn (string $favorite): bool => $favorite !== $name));
            } else {
                $favorites[] = $name;
            }
        }

        $_SESSION['cobalt_favorite_databases'] = array_slice($favorites, 0, 20);
        $back = (string) ($request->post['back'] ?? '/databases');

        return Response::redirect($request->url(str_starts_with($back, '/databases') ? $back : '/databases'));
    }

    public function home(Request $request): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $databases = $this->databases($server);
        $totalBytes = array_sum(array_column($databases, 'bytes'));
        $byName = [];

        foreach ($databases as $database) {
            $byName[$database['name']] = $database;
        }

        $recent = [];
        $recentNames = array_values(array_unique((array) ($_SESSION['cobalt_recent_databases'] ?? [])));

        foreach ($recentNames as $name) {
            if (isset($byName[$name])) {
                $recent[] = $byName[$name];
            }
        }

        $favoriteNames = array_values(array_intersect(
            (array) ($_SESSION['cobalt_favorite_databases'] ?? []),
            array_keys($byName),
        ));
        $favorites = array_map(static fn (string $name): array => $byName[$name], $favoriteNames);

        $largest = $databases;
        usort($largest, static fn (array $a, array $b): int => $b['bytes'] <=> $a['bytes']);
        $largest = array_slice($largest, 0, 5);

        foreach ($largest as &$database) {
            $database['share'] = $totalBytes > 0 ? round($database['bytes'] / $totalBytes * 100, 1) : 0;
        }
        unset($database);

        return Response::html($this->view->render('home.html.twig', [
            'server' => $this->serverInfo($server),
            'total_databases' => count($databases),
            'total_tables' => array_sum(array_column($databases, 'tables')),
            'total_size' => self::bytes($totalBytes),
            'largest' => $largest,
            'recent' => $recent,
            'favorites' => $favorites,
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
