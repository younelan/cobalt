<?php

declare(strict_types=1);

namespace Cobalt\Db;

/**
 * Database server credentials. Live in the session for the length of a login and
 * never written to disk.
 */
final class Credentials
{
    public const DEFAULT_PORT = 3306;

    public function __construct(
        public readonly string $host,
        public readonly int $port,
        public readonly string $username,
        #[\SensitiveParameter] public readonly string $password,
        public readonly string $driver = 'mysql',
        public readonly ?string $database = null,
    ) {
    }

    /**
     * "host", "host:3307" and "127.0.0.1:3307" are all accepted. Null when the form is
     * incomplete, so the caller can render a field error instead of attempting a connect.
     *
     * @param array<string, mixed> $input
     */
    public static function fromInput(array $input): ?self
    {
        $host = trim((string) ($input['host'] ?? ''));
        $username = trim((string) ($input['username'] ?? ''));

        if ($host === '' || $username === '') {
            return null;
        }

        $driver = (string) ($input['driver'] ?? 'mysql');
        $driver = in_array($driver, ['mysql', 'pgsql'], true) ? $driver : 'mysql';
        $port = $driver === 'pgsql' ? 5432 : self::DEFAULT_PORT;

        if (preg_match('/^(.+):(\d{1,5})$/', $host, $matches) === 1) {
            $host = $matches[1];
            $port = (int) $matches[2];
        }
        $database = trim((string) ($input['database'] ?? ''));

        return new self(
            $host,
            $port > 0 ? $port : ($driver === 'pgsql' ? 5432 : self::DEFAULT_PORT),
            $username,
            (string) ($input['password'] ?? ''),
            $driver,
            $database === '' ? null : $database,
        );
    }

    public function dsn(): string
    {
        return \Cobalt\Db\Driver\Drivers::for($this->driver)->dsn($this);
    }

    /**
     * @return array{host: string, port: int, username: string, password: string}
     */
    public function toSession(): array
    {
        return [
            'host' => $this->host,
            'port' => $this->port,
            'username' => $this->username,
            'password' => $this->password,
            'driver' => $this->driver,
            'database' => $this->database,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromSession(array $data): ?self
    {
        $host = $data['host'] ?? null;
        $username = $data['username'] ?? null;

        if (!is_string($host) || $host === '' || !is_string($username) || $username === '') {
            return null;
        }

        return new self(
            $host,
            (int) ($data['port'] ?? self::DEFAULT_PORT),
            $username,
            (string) ($data['password'] ?? ''),
            (string) ($data['driver'] ?? 'mysql'),
            isset($data['database']) && $data['database'] !== '' ? (string) $data['database'] : null,
        );
    }

    public function withDatabase(?string $database): self
    {
        return new self($this->host, $this->port, $this->username, $this->password, $this->driver, $database);
    }

    public function serverLabel(): string
    {
        return $this->port === self::DEFAULT_PORT
            ? $this->host
            : $this->host . ':' . $this->port;
    }
}
