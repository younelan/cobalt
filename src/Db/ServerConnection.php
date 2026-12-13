<?php

declare(strict_types=1);

namespace Cobalt\Db;

use Cobalt\Db\Driver\Ddl;
use Cobalt\Db\Driver\Driver;
use Cobalt\Db\Driver\Drivers;
use Cobalt\Db\Users\UserAdmin;
use Cobalt\Db\Driver\Introspector;
use Cobalt\Db\Schema\Schema;
use PDO;
use PDOException;

/**
 * One live server connection. The driver supplies the dialect: DSN, quoting, capabilities,
 * introspection and DDL. Nothing here knows which engine is behind it.
 */
final class ServerConnection
{
    private function __construct(
        private readonly PDO $pdo,
        public readonly Credentials $credentials,
        private readonly Driver $driver,
        private readonly ?MetadataCache $cache = null,
    ) {
    }

    public static function open(Credentials $credentials, ?MetadataCache $cache = null, ?DriverHealth $health = null): self
    {
        $driver = Drivers::for($credentials->driver);
        $health ??= new DriverHealth(dirname(__DIR__, 2) . '/storage/cache/pgsql-health.json');

        if ($driver->key() === 'pgsql' && !in_array(PHP_SAPI, ['cli', 'cli-server'], true) && !(defined('COBALT_POSTGRES_WEB') && COBALT_POSTGRES_WEB)) {
            throw ConnectionFailed::webDisabled();
        }

        if ($driver->key() === 'pgsql' && $health->isSuspended()) {
            throw ConnectionFailed::suspended();
        }

        if ($driver->key() === 'pgsql') {
            $health->begin();
        }

        try {
            $pdo = new PDO(
                $driver->dsn($credentials),
                $credentials->username,
                $credentials->password,
                $driver->pdoOptions(),
            );
        } catch (PDOException $e) {
            if ($driver->key() === 'pgsql') {
                $health->success();
            }

            throw ConnectionFailed::fromPdo($e);
        }

        if ($driver->key() === 'pgsql') {
            $health->success();
        }

        return new self($pdo, $credentials, $driver, $cache);
    }

    private ?string $currentCatalog = null;

    /**
     * A connection to another catalog. MySQL uses one connection for all databases; PostgreSQL
     * needs a new connection per database.
     */
    public function forCatalog(string $catalog): self
    {
        if ($this->driver->key() !== 'pgsql' || $this->currentCatalog() === $catalog) {
            return $this;
        }

        return self::open($this->credentials->withDatabase($catalog), $this->cache);
    }

    private function currentCatalog(): string
    {
        return $this->currentCatalog ??= (string) $this->pdo->query('SELECT current_database()')->fetchColumn();
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function driver(): Driver
    {
        return $this->driver;
    }

    public function ddl(): Ddl
    {
        return $this->driver->ddl();
    }

    private ?Privileges $privileges = null;

    public function privileges(): ?Privileges
    {
        if ($this->privileges !== null) {
            return $this->privileges;
        }

        try {
            if ($this->driver->key() === 'mysql') {
                $rows = $this->pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_NUM);
                $this->privileges = Privileges::fromMySqlGrants(
                    array_map(static fn (array $row): string => (string) $row[0], $rows),
                );

                return $this->privileges;
            }

            $database = (string) $this->pdo->query('SELECT current_database()')->fetchColumn();
            $rows = $this->pdo->query(
                "SELECT c.relname,
                        has_table_privilege(c.oid, 'SELECT') AS can_select,
                        has_table_privilege(c.oid, 'INSERT') AS can_insert,
                        has_table_privilege(c.oid, 'UPDATE') AS can_update,
                        has_table_privilege(c.oid, 'DELETE') AS can_delete,
                        (pg_get_userbyid(c.relowner) = current_user) AS can_alter
                 FROM pg_class c
                 JOIN pg_namespace n ON n.oid = c.relnamespace
                 WHERE c.relkind = 'r' AND n.nspname = 'public'",
            )->fetchAll();
            $rules = [];

            foreach ($rows as $row) {
                $privileges = [];

                foreach (['SELECT' => 'can_select', 'INSERT' => 'can_insert', 'UPDATE' => 'can_update', 'DELETE' => 'can_delete', 'ALTER' => 'can_alter'] as $name => $flag) {
                    if (($row[$flag] === true || $row[$flag] === 1 || $row[$flag] === '1')) {
                        $privileges[] = $name;
                    }
                }

                $rules[] = ['privileges' => $privileges, 'database' => $database, 'table' => (string) $row['relname']];
            }

            return $this->privileges = Privileges::fromRules($rules);
        } catch (PDOException) {
            return null;
        }
    }

    public function capabilities(): Capabilities
    {
        return $this->driver->capabilities();
    }

    public function introspector(): Introspector
    {
        return $this->driver->introspector($this->pdo);
    }

    /**
     * @return list<string>
     */
    public function userAdmin(): UserAdmin
    {
        return $this->driver->userAdmin($this->pdo);
    }

    public function catalogs(): array
    {
        return $this->introspector()->catalogs();
    }

    /**
     * @return list<array{name: string, tables: int, bytes: int}>
     */
    public function databases(): array
    {
        if ($this->driver->key() !== 'pgsql') {
            return $this->introspector()->databases();
        }

        // PostgreSQL needs a connection per database to count its tables.
        $databases = [];

        foreach ($this->catalogs() as $catalog) {
            $tables = 0;
            $bytes = 0;

            try {
                $connection = $this->forCatalog($catalog);
                $pdo = $connection->pdo();
                $tables = (int) $pdo->query(
                    "SELECT COUNT(*) FROM pg_class c
                     JOIN pg_namespace n ON n.oid = c.relnamespace
                     WHERE c.relkind = 'r' AND n.nspname = 'public'",
                )->fetchColumn();
                $statement = $pdo->prepare('SELECT pg_database_size(?)');
                $statement->execute([$catalog]);
                $bytes = (int) $statement->fetchColumn();
            } catch (PDOException) {
                // A database we cannot open keeps zero counts.
            }

            $databases[] = ['name' => $catalog, 'tables' => $tables, 'bytes' => $bytes];
        }

        return $databases;
    }

    public function version(): string
    {
        try {
            return $this->driver->version($this->pdo);
        } catch (PDOException) {
            return '';
        }
    }

    public function currentUser(): string
    {
        try {
            return $this->driver->currentUser($this->pdo) ?: $this->credentials->username;
        } catch (PDOException) {
            return $this->credentials->username;
        }
    }

    /**
     * The introspected schema for one database, cached briefly when a cache is configured.
     */
    /**
     * @return list<string>
     */
    public function schemas(string $catalog): array
    {
        return $this->introspector()->schemas($catalog);
    }

    public function schema(string $catalog, ?string $schema = null): Schema
    {
        $build = fn (): Schema => $this->introspector()->schema($catalog, $schema);

        if ($this->cache === null) {
            return $build();
        }

        $key = sprintf(
            'schema|%s|%s|%d|%s|%s|%s',
            $this->driver->key(),
            $this->credentials->host,
            $this->credentials->port,
            $catalog,
            $this->version(),
            $schema ?? '',
        );

        $schema = $this->cache->remember($key, $build);

        return $schema instanceof Schema ? $schema : $build();
    }
}
