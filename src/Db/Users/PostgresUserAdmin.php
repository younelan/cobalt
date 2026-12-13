<?php

declare(strict_types=1);

namespace Cobalt\Db\Users;

use PDO;
use RuntimeException;

final class PostgresUserAdmin implements UserAdmin
{
    private const SERVER_PRIVILEGES = ['LOGIN', 'SUPERUSER', 'CREATEDB', 'CREATEROLE'];

    private const DATABASE_PRIVILEGES = ['CONNECT', 'CREATE', 'TEMPORARY'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function users(): array
    {
        $rows = $this->pdo->query(
            "SELECT rolname, rolcanlogin, rolsuper, rolcreatedb, rolcreaterole
             FROM pg_roles WHERE rolname NOT LIKE 'pg\\_%' ORDER BY rolname",
        )->fetchAll();

        return array_values(array_map(fn (array $row): array => [
            'name' => (string) $row['rolname'],
            'host' => null,
            'attributes' => [
                'LOGIN' => $this->bool($row['rolcanlogin']),
                'SUPERUSER' => $this->bool($row['rolsuper']),
                'CREATEDB' => $this->bool($row['rolcreatedb']),
                'CREATEROLE' => $this->bool($row['rolcreaterole']),
            ],
        ], $rows));
    }

    public function grants(string $name, ?string $host = null): array
    {
        $lines = [];
        $attributes = array_keys(array_filter($this->attributes($name)));

        if ($attributes !== []) {
            $lines[] = 'ROLE ATTRIBUTES: ' . implode(', ', $attributes);
        }

        foreach ($this->databaseMatrix($name) as $database => $privileges) {
            $granted = array_keys(array_filter($privileges));

            if ($granted !== []) {
                $lines[] = implode(', ', $granted) . ' ON DATABASE ' . $database;
            }
        }

        return $lines;
    }

    public function create(string $name, ?string $host, string $password): void
    {
        if (strlen($password) < 8) {
            throw new RuntimeException('Passwords must be at least 8 characters.');
        }

        $this->pdo->exec(sprintf(
            'CREATE ROLE %s LOGIN PASSWORD %s',
            $this->identifier($name),
            $this->pdo->quote($password),
        ));
    }

    public function drop(string $name, ?string $host): void
    {
        // Dropping the role removes its grants anyway; revoke database privileges first so
        // PostgreSQL does not refuse the drop. Owned objects still block it, as they should.
        $matrix = $this->databaseMatrix($name);
        $this->pdo->beginTransaction();

        try {
            foreach ($matrix as $database => $privileges) {
                $granted = array_keys(array_filter($privileges));

                if ($granted !== []) {
                    $this->pdo->exec(sprintf(
                        'REVOKE %s ON DATABASE %s FROM %s',
                        implode(', ', $granted),
                        $this->identifier($database),
                        $this->identifier($name),
                    ));
                }
            }

            $this->pdo->exec('DROP ROLE IF EXISTS ' . $this->identifier($name));
            $this->pdo->commit();
        } catch (\Throwable $failed) {
            $this->pdo->rollBack();

            throw $failed;
        }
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
        $this->setAttributes($name, $host, array_fill_keys($privileges, true));
    }

    public function revokeServer(string $name, ?string $host, array $privileges): void
    {
        $this->setAttributes($name, $host, array_fill_keys($privileges, false));
    }

    public function grantDatabase(string $name, ?string $host, string $database, array $privileges): void
    {
        $this->pdo->exec(sprintf(
            'GRANT %s ON DATABASE %s TO %s',
            $this->privilegeList($privileges),
            $this->identifier($database),
            $this->identifier($name),
        ));
    }

    public function revokeDatabase(string $name, ?string $host, string $database, array $privileges): void
    {
        $this->pdo->exec(sprintf(
            'REVOKE %s ON DATABASE %s FROM %s',
            $this->privilegeList($privileges),
            $this->identifier($database),
            $this->identifier($name),
        ));
    }

    public function databaseMatrix(string $name, ?string $host = null): array
    {
        $statement = $this->pdo->prepare(
            "SELECT d.datname,
                    has_database_privilege(r.oid, d.oid, 'CONNECT') AS can_connect,
                    has_database_privilege(r.oid, d.oid, 'CREATE') AS can_create,
                    has_database_privilege(r.oid, d.oid, 'TEMPORARY') AS can_temporary
             FROM pg_database d CROSS JOIN pg_roles r
             WHERE r.rolname = ? AND d.datallowconn AND NOT d.datistemplate
             ORDER BY d.datname",
        );
        $statement->execute([$name]);

        $matrix = [];

        foreach ($statement->fetchAll() as $row) {
            $matrix[(string) $row['datname']] = [
                'CONNECT' => $this->bool($row['can_connect']),
                'CREATE' => $this->bool($row['can_create']),
                'TEMPORARY' => $this->bool($row['can_temporary']),
            ];
        }

        return $matrix;
    }

    public function attributes(string $name, ?string $host = null): array
    {
        $statement = $this->pdo->prepare(
            'SELECT rolcanlogin, rolsuper, rolcreatedb, rolcreaterole FROM pg_roles WHERE rolname = ?',
        );
        $statement->execute([$name]);
        $row = $statement->fetch();

        if (!is_array($row)) {
            return [];
        }

        return [
            'LOGIN' => $this->bool($row['rolcanlogin']),
            'SUPERUSER' => $this->bool($row['rolsuper']),
            'CREATEDB' => $this->bool($row['rolcreatedb']),
            'CREATEROLE' => $this->bool($row['rolcreaterole']),
        ];
    }

    public function setAttributes(string $name, ?string $host, array $attributes): void
    {
        $parts = [];

        foreach ($attributes as $attribute => $enabled) {
            $attribute = strtoupper($attribute);
            $parts[] = match ($attribute) {
                'LOGIN' => $enabled ? 'LOGIN' : 'NOLOGIN',
                'SUPERUSER' => $enabled ? 'SUPERUSER' : 'NOSUPERUSER',
                'CREATEDB' => $enabled ? 'CREATEDB' : 'NOCREATEDB',
                'CREATEROLE' => $enabled ? 'CREATEROLE' : 'NOCREATEROLE',
                default => throw new RuntimeException('Unknown role attribute: ' . $attribute),
            };
        }

        if ($parts === []) {
            throw new RuntimeException('Choose at least one attribute.');
        }

        $this->pdo->exec(sprintf(
            'ALTER ROLE %s WITH %s',
            $this->identifier($name),
            implode(' ', $parts),
        ));
    }

    public function label(string $name, ?string $host): string
    {
        return $name;
    }

    /**
     * @param list<string> $privileges
     */
    private function privilegeList(array $privileges): string
    {
        $privileges = array_values(array_intersect(array_map('strtoupper', $privileges), self::DATABASE_PRIVILEGES));

        if ($privileges === []) {
            throw new RuntimeException('Choose at least one privilege.');
        }

        return implode(', ', $privileges);
    }

    private function bool(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 't';
    }

    private function identifier(string $name): string
    {
        return '"' . str_replace('"', '""', $name) . '"';
    }
}
