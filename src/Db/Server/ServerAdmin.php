<?php

declare(strict_types=1);

namespace Cobalt\Db\Server;

use PDO;

interface ServerAdmin
{
    /**
     * @return array<string, string>
     */
    public function status(PDO $pdo): array;

    /**
     * @return array<string, string>
     */
    public function variables(PDO $pdo): array;

    /**
     * @return list<array{id: string, user: string, host: string, database: string, command: string, time: string, state: string, query: string}>
     */
    public function processes(PDO $pdo): array;
}
