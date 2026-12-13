<?php

declare(strict_types=1);

namespace Cobalt\Store;

use PDO;
use RuntimeException;

/**
 * Cobalt's own data: users and their saved connections. SQLite, in config/ so no server is
 * needed to boot and the file is outside the document root.
 */
final class AccountStore
{
    private readonly PDO $pdo;

    public function __construct(string $path)
    {
        $fresh = !is_file($path) && $path !== ':memory:';
        $this->pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        $this->migrate();

        if ($fresh && is_file($path)) {
            chmod($path, 0o600);
        }
    }

    public function createUser(string $username, string $password): int
    {
        if (trim($username) === '' || strlen($password) < 8) {
            throw new RuntimeException('A username and a password of at least 8 characters are required.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO users (username, password_hash, created_at) VALUES (?, ?, ?)',
        );
        $statement->execute([$username, password_hash($password, PASSWORD_DEFAULT), gmdate('c')]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function verify(string $username, string $password): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM users WHERE username = ?');
        $statement->execute([$username]);
        $user = $statement->fetch();

        if (!is_array($user) || !password_verify($password, (string) $user['password_hash'])) {
            return null;
        }

        return $user;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function userById(int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM users WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function connections(int $userId): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM connections WHERE user_id = ? ORDER BY name');
        $statement->execute([$userId]);

        return $statement->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function connection(int $userId, int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM connections WHERE id = ? AND user_id = ?');
        $statement->execute([$id, $userId]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @param array{name: string, driver: string, host: string, port: int, username: string, password: string, database: ?string} $data
     */
    public function addConnection(int $userId, array $data): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO connections (user_id, name, driver, host, port, username, password, database_name, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        );
        $statement->execute([
            $userId,
            $data['name'],
            $data['driver'],
            $data['host'],
            $data['port'],
            $data['username'],
            $data['password'],
            $data['database'],
            gmdate('c'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function deleteConnection(int $userId, int $id): void
    {
        $statement = $this->pdo->prepare('DELETE FROM connections WHERE id = ? AND user_id = ?');
        $statement->execute([$id, $userId]);
    }

    private function migrate(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                created_at TEXT NOT NULL
            )',
        );
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS connections (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                name TEXT NOT NULL,
                driver TEXT NOT NULL,
                host TEXT NOT NULL,
                port INTEGER NOT NULL,
                username TEXT NOT NULL,
                password TEXT NOT NULL,
                database_name TEXT,
                created_at TEXT NOT NULL
            )',
        );
    }
}
