<?php

declare(strict_types=1);

namespace Cobalt\Db\Driver;

use Cobalt\Db\Capabilities;
use Cobalt\Db\Credentials;
use Cobalt\Db\PostgresDdl;
use Cobalt\Db\PostgresIntrospector;
use PDO;
use PDOException;

final class PostgresDriver implements Driver
{
    public function key(): string
    {
        return Drivers::PGSQL;
    }

    public function label(): string
    {
        return 'PostgreSQL';
    }

    public function dsn(Credentials $credentials): string
    {
        // A blank database connects to a maintenance database so the list can be browsed.
        $database = $credentials->database ?? 'postgres';

        return sprintf(
            'pgsql:host=%s;port=%d%s',
            $credentials->host,
            $credentials->port,
            $database !== null && $database !== '' ? ';dbname=' . $database : '',
        );
    }

    public function pdoOptions(): array
    {
        return [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        ];
    }

    public function quote(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }

    public function defaultSchema(?string $catalog): string
    {
        return 'public';
    }

    public function defaultEngine(): string
    {
        return 'PostgreSQL';
    }

    public function types(): array
    {
        return [
            'integer', 'bigint', 'smallint', 'boolean',
            'numeric(10,2)', 'double precision', 'real',
            'varchar(190)', 'varchar(255)', 'text',
            'date', 'timestamp', 'timestamptz', 'time', 'interval',
            'jsonb', 'uuid', 'bytea',
        ];
    }

    public function capabilities(): Capabilities
    {
        return Capabilities::postgres();
    }

    public function introspector(PDO $pdo): Introspector
    {
        return new PostgresIntrospector($pdo);
    }

    public function ddl(): Ddl
    {
        return new PostgresDdl();
    }

    public function version(PDO $pdo): string
    {
        try {
            $version = $pdo->query('SHOW server_version')->fetchColumn();
        } catch (PDOException) {
            return '';
        }

        return is_string($version) ? $version : '';
    }

    public function currentUser(PDO $pdo): string
    {
        try {
            $user = $pdo->query('SELECT current_user')->fetchColumn();
        } catch (PDOException) {
            return '';
        }

        return is_string($user) ? $user : '';
    }
}
