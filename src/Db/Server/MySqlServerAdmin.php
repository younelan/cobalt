<?php

declare(strict_types=1);

namespace Cobalt\Db\Server;

use PDO;

final class MySqlServerAdmin implements ServerAdmin
{
    public function status(PDO $pdo): array
    {
        $rows = $pdo->query('SHOW GLOBAL STATUS')->fetchAll(PDO::FETCH_KEY_PAIR);
        $status = [];

        foreach ($rows as $name => $value) {
            $status[(string) $name] = (string) $value;
        }

        ksort($status);

        return $status;
    }

    public function variables(PDO $pdo): array
    {
        $rows = $pdo->query('SHOW GLOBAL VARIABLES')->fetchAll(PDO::FETCH_KEY_PAIR);
        $variables = [];

        foreach ($rows as $name => $value) {
            $variables[(string) $name] = (string) $value;
        }

        ksort($variables);

        return $variables;
    }

    public function processes(PDO $pdo): array
    {
        $processes = [];

        foreach ($pdo->query('SHOW FULL PROCESSLIST')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $processes[] = [
                'id' => (string) ($row['Id'] ?? ''),
                'user' => (string) ($row['User'] ?? ''),
                'host' => (string) ($row['Host'] ?? ''),
                'database' => (string) ($row['db'] ?? ''),
                'command' => (string) ($row['Command'] ?? ''),
                'time' => (string) ($row['Time'] ?? ''),
                'state' => (string) ($row['State'] ?? ''),
                'query' => (string) ($row['Info'] ?? ''),
            ];
        }

        return $processes;
    }
}
