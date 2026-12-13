<?php

declare(strict_types=1);

namespace Cobalt\Db;

use Cobalt\Db\Driver\Ddl;
use Cobalt\Db\Driver\Driver;
use Cobalt\Db\Driver\Drivers;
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
        if ($this->driver->key() !== 'mysql') {
            return null;
        }

        if ($this->privileges === null) {
            try {
                $rows = $this->pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_NUM);
                $this->privileges = Privileges::fromMySqlGrants(array_map(static fn (array $row): string => (string) $row[0], $rows));
            } catch (PDOException) {
                return null;
            }
        }

        return $this->privileges;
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
    public function catalogs(): array
    {
        return $this->introspector()->catalogs();
    }

    /**
     * @return list<array{name: string, tables: int, bytes: int}>
     */
    public function databases(): array
    {
        return $this->introspector()->databases();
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
    public function schema(string $catalog): Schema
    {
        $build = fn (): Schema => $this->introspector()->schema($catalog);

        if ($this->cache === null) {
            return $build();
        }

        $key = sprintf(
            'schema|%s|%s|%d|%s|%s',
            $this->driver->key(),
            $this->credentials->host,
            $this->credentials->port,
            $catalog,
            $this->version(),
        );

        $schema = $this->cache->remember($key, $build);

        return $schema instanceof Schema ? $schema : $build();
    }
}
