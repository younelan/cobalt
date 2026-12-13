<?php

declare(strict_types=1);

namespace Cobalt\Db\Server;

use PDO;

final class PostgresServerAdmin implements ServerAdmin
{
    public function status(PDO $pdo): array
    {
        $database = $pdo->query(
            'SELECT COALESCE(sum(xact_commit), 0) AS commits,
                    COALESCE(sum(xact_rollback), 0) AS rollbacks,
                    COALESCE(sum(blks_read), 0) AS blocks_read,
                    COALESCE(sum(blks_hit), 0) AS blocks_hit
             FROM pg_stat_database',
        )->fetch(PDO::FETCH_ASSOC) ?: [];

        $activity = $pdo->query(
            "SELECT count(*) AS connections,
                    count(*) FILTER (WHERE state = 'active') AS active
             FROM pg_stat_activity",
        )->fetch(PDO::FETCH_ASSOC) ?: [];

        $uptime = $pdo->query("SELECT extract(epoch FROM now() - pg_postmaster_start_time())::bigint")
            ->fetchColumn();

        return [
            'Active connections' => (string) ($activity['active'] ?? '0'),
            'Connections' => (string) ($activity['connections'] ?? '0'),
            'Transactions committed' => (string) ($database['commits'] ?? '0'),
            'Transactions rolled back' => (string) ($database['rollbacks'] ?? '0'),
            'Blocks read' => (string) ($database['blocks_read'] ?? '0'),
            'Blocks hit' => (string) ($database['blocks_hit'] ?? '0'),
            'Uptime (seconds)' => (string) (int) $uptime,
        ];
    }

    public function variables(PDO $pdo): array
    {
        $variables = [];

        foreach ($pdo->query('SELECT name, setting FROM pg_settings ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR) as $name => $value) {
            $variables[(string) $name] = (string) $value;
        }

        return $variables;
    }

    public function processes(PDO $pdo): array
    {
        $rows = $pdo->query(
            'SELECT pid, usename, client_addr, datname, state, query, '
            . "COALESCE(extract(epoch FROM now() - query_start)::bigint, 0) AS age "
            . 'FROM pg_stat_activity ORDER BY query_start NULLS LAST',
        )->fetchAll(PDO::FETCH_ASSOC);
        $processes = [];

        foreach ($rows as $row) {
            $processes[] = [
                'id' => (string) ($row['pid'] ?? ''),
                'user' => (string) ($row['usename'] ?? ''),
                'host' => (string) ($row['client_addr'] ?? ''),
                'database' => (string) ($row['datname'] ?? ''),
                'command' => (string) ($row['state'] ?? ''),
                'time' => (string) ($row['age'] ?? ''),
                'state' => '',
                'query' => (string) ($row['query'] ?? ''),
            ];
        }

        return $processes;
    }
}
