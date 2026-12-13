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

        $port = self::DEFAULT_PORT;

        if (preg_match('/^(.+):(\d{1,5})$/', $host, $matches) === 1) {
            $host = $matches[1];
            $port = (int) $matches[2];
        }

        return new self($host, $port > 0 ? $port : self::DEFAULT_PORT, $username, (string) ($input['password'] ?? ''));
    }

    public function dsn(): string
    {
        return sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $this->host, $this->port);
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
        );
    }

    public function serverLabel(): string
    {
        return $this->port === self::DEFAULT_PORT
            ? $this->host
            : $this->host . ':' . $this->port;
    }
}
