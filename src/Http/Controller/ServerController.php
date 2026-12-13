<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\ServerConnection;
use Cobalt\Http\Request;
use Cobalt\Http\Response;

final class ServerController extends Controller
{
    public function index(Request $request): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $admin = $server->driver()->serverAdmin($server->pdo());
        $status = $admin->status($server->pdo());
        $variables = $admin->variables($server->pdo());
        $processes = $admin->processes($server->pdo());

        return Response::html($this->view->render('server/index.html.twig', [
            'server' => $this->serverInfo($server),
            'status' => $status,
            'variables' => $variables,
            'processes' => $processes,
            'metrics' => $this->metrics($server, $status),
            'is_pgsql' => $server->driver()->key() === 'pgsql',
            'sql_url' => $request->url('/sql'),
            'home_url' => $request->url('/'),
        ]));
    }

    /**
     * @param array<string, string> $status
     * @return list<array{label: string, value: string}>
     */
    private function metrics(ServerConnection $server, array $status): array
    {
        if ($server->driver()->key() === 'pgsql') {
            return [
                ['label' => 'Active connections', 'value' => $status['Active connections'] ?? '0'],
                ['label' => 'Connections', 'value' => $status['Connections'] ?? '0'],
                ['label' => 'Transactions committed', 'value' => $status['Transactions committed'] ?? '0'],
                ['label' => 'Transactions rolled back', 'value' => $status['Transactions rolled back'] ?? '0'],
                ['label' => 'Uptime', 'value' => self::duration((int) ($status['Uptime (seconds)'] ?? 0))],
            ];
        }

        return [
            ['label' => 'Uptime', 'value' => self::duration((int) ($status['Uptime'] ?? 0))],
            ['label' => 'Threads connected', 'value' => $status['Threads_connected'] ?? '0'],
            ['label' => 'Threads running', 'value' => $status['Threads_running'] ?? '0'],
            ['label' => 'Queries', 'value' => $status['Queries'] ?? '0'],
            ['label' => 'Connections', 'value' => $status['Connections'] ?? '0'],
            ['label' => 'Slow queries', 'value' => $status['Slow_queries'] ?? '0'],
            ['label' => 'Bytes received', 'value' => self::bytes((int) ($status['Bytes_received'] ?? 0))],
            ['label' => 'Bytes sent', 'value' => self::bytes((int) ($status['Bytes_sent'] ?? 0))],
        ];
    }

    private static function duration(int $seconds): string
    {
        if ($seconds <= 0) {
            return '—';
        }

        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($days > 0) {
            return $days . 'd ' . $hours . 'h';
        }

        return $hours > 0 ? $hours . 'h ' . $minutes . 'm' : $minutes . 'm';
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

        return ($unit === 0 ? (string) (int) $value : number_format($value, $value < 10 ? 1 : 0)) . ' ' . $units[$unit];
    }
}
