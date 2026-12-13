<?php

declare(strict_types=1);

namespace Cobalt\Db\Users;

use PDO;
use RuntimeException;

final class MySqlUserAdmin implements UserAdmin
{
    private const SERVER_PRIVILEGES = [
        'SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'DROP', 'ALTER', 'INDEX',
        'REFERENCES', 'CREATE USER', 'PROCESS', 'RELOAD', 'SHOW DATABASES', 'SUPER',
        'FILE', 'REPLICATION CLIENT', 'REPLICATION SLAVE', 'SHUTDOWN',
    ];

    private const DATABASE_PRIVILEGES = [
        'SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'DROP', 'ALTER', 'INDEX',
        'REFERENCES', 'CREATE VIEW', 'SHOW VIEW', 'TRIGGER', 'EXECUTE',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function users(): array
    {
        $rows = $this->pdo->query(
            "SELECT user, host FROM mysql.user
             WHERE user NOT IN ('mysql.sys', 'mysql.session', 'mysql.infoschema') AND user <> ''
             ORDER BY user, host",
        )->fetchAll();

        return array_values(array_map(static fn (array $row): array => [
            'name' => (string) $row['user'],
            'host' => (string) $row['host'],
            'attributes' => [],
        ], $rows));
    }

    public function grants(string $name, ?string $host = null): array
    {
        $statement = $this->pdo->query('SHOW GRANTS FOR ' . $this->account($name, $host));

        return array_map(static fn (array $row): string => (string) $row[0], $statement->fetchAll(PDO::FETCH_NUM));
    }

    public function create(string $name, ?string $host, string $password): void
    {
        if (strlen($password) < 8) {
            throw new RuntimeException('Passwords must be at least 8 characters.');
        }

        $this->pdo->exec('CREATE USER ' . $this->account($name, $host) . ' IDENTIFIED BY ' . $this->pdo->quote($password));
    }

    public function drop(string $name, ?string $host): void
    {
        $this->pdo->exec('DROP USER IF EXISTS ' . $this->account($name, $host));
    }

    public function serverPrivileges(): array
    {
        return self::SERVER_PRIVILEGES;
    }

    public function databasePrivileges(): array
    {
        return self::DATABASE_PRIVILEGES;
    }

    public function grantServer(string $name, ?string $host, array $privileges): void
    {
        $this->pdo->exec(sprintf(
            'GRANT %s ON *.* TO %s',
            $this->privilegeList($privileges, self::SERVER_PRIVILEGES),
            $this->account($name, $host),
        ));
    }

    public function revokeServer(string $name, ?string $host, array $privileges): void
    {
        $this->pdo->exec(sprintf(
            'REVOKE %s ON *.* FROM %s',
            $this->privilegeList($privileges, self::SERVER_PRIVILEGES),
            $this->account($name, $host),
        ));
    }

    public function grantDatabase(string $name, ?string $host, string $database, array $privileges): void
    {
        $this->pdo->exec(sprintf(
            'GRANT %s ON %s.* TO %s',
            $this->privilegeList($privileges, self::DATABASE_PRIVILEGES),
            $this->identifier($database),
            $this->account($name, $host),
        ));
    }

    public function revokeDatabase(string $name, ?string $host, string $database, array $privileges): void
    {
        $this->pdo->exec(sprintf(
            'REVOKE %s ON %s.* FROM %s',
            $this->privilegeList($privileges, self::DATABASE_PRIVILEGES),
            $this->identifier($database),
            $this->account($name, $host),
        ));
    }

    public function databaseMatrix(string $name, ?string $host): array
    {
        return [];
    }

    public function attributes(string $name, ?string $host): array
    {
        return [];
    }

    public function setAttributes(string $name, ?string $host, array $attributes): void
    {
        throw new RuntimeException('MySQL accounts do not have role attributes; grant privileges instead.');
    }

    public function label(string $name, ?string $host): string
    {
        return $name . '@' . ($host ?? '%');
    }

    /**
     * @param list<string> $privileges
     * @param list<string> $allowed
     */
    private function privilegeList(array $privileges, array $allowed): string
    {
        $privileges = array_values(array_intersect(array_unique($privileges), $allowed));

        if ($privileges === []) {
            throw new RuntimeException('Choose at least one privilege.');
        }

        return implode(', ', $privileges);
    }

    private function account(string $name, ?string $host): string
    {
        return $this->pdo->quote($name) . '@' . $this->pdo->quote($host ?? '%');
    }

    private function identifier(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }
}
