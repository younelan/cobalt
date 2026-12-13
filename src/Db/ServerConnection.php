<?php

declare(strict_types=1);

namespace Cobalt\Db;

use PDO;
use PDOException;

/**
 * One live MySQL server connection. PDO does the executing; this class adds only the
 * server-level reads cobalt needs and the error mapping PDO does not provide.
 */
final class ServerConnection
{
    private function __construct(
        private readonly PDO $pdo,
        public readonly Credentials $credentials,
    ) {
    }

    public static function open(Credentials $credentials): self
    {
        try {
            $pdo = new PDO($credentials->dsn(), $credentials->username, $credentials->password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
            ]);
        } catch (PDOException $e) {
            throw ConnectionFailed::fromPdo($e);
        }

        return new self($pdo, $credentials);
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function version(): string
    {
        try {
            return (string) $this->pdo->query('SELECT VERSION()')->fetchColumn();
        } catch (PDOException) {
            return '';
        }
    }

    public function currentUser(): string
    {
        try {
            return (string) $this->pdo->query('SELECT CURRENT_USER()')->fetchColumn();
        } catch (PDOException) {
            return $this->credentials->username;
        }
    }

    /**
     * Databases visible to this user, with table counts and on-disk size when the server
     * lets us read information_schema.
     *
     * @return list<array{name: string, tables: int, bytes: int}>
     */
    public function databases(): array
    {
        $names = $this->pdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN);
        $stats = $this->databaseStats();
        $databases = [];

        foreach ($names as $name) {
            if (!is_string($name)) {
                continue;
            }

            $databases[] = [
                'name' => $name,
                'tables' => (int) ($stats[$name]['tables'] ?? 0),
                'bytes' => (int) ($stats[$name]['bytes'] ?? 0),
            ];
        }

        return $databases;
    }

    /**
     * @return array<string, array{tables: int, bytes: int}>
     */
    private function databaseStats(): array
    {
        $sql = <<<'SQL'
            SELECT TABLE_SCHEMA AS db_name,
                   COUNT(*) AS table_count,
                   COALESCE(SUM(DATA_LENGTH + INDEX_LENGTH), 0) AS bytes
            FROM information_schema.TABLES
            WHERE TABLE_TYPE IN ('BASE TABLE', 'VIEW')
            GROUP BY TABLE_SCHEMA
            SQL;

        try {
            $stats = [];

            foreach ($this->pdo->query($sql)->fetchAll() as $row) {
                $stats[(string) $row['db_name']] = [
                    'tables' => (int) $row['table_count'],
                    'bytes' => (int) $row['bytes'],
                ];
            }

            return $stats;
        } catch (PDOException) {
            // Statistics are a convenience; the database list must still render.
            return [];
        }
    }
}
