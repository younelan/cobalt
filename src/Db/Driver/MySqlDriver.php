<?php

declare(strict_types=1);

namespace Cobalt\Db\Driver;

use Cobalt\Db\Capabilities;
use Cobalt\Db\Credentials;
use Cobalt\Db\Ddl\MySqlDdl;
use Cobalt\Db\MySqlIntrospector;
use Cobalt\Db\Server\MySqlServerAdmin;
use Cobalt\Db\Users\MySqlUserAdmin;
use Cobalt\Db\Server\ServerAdmin;
use Cobalt\Db\Users\UserAdmin;
use PDO;

final class MySqlDriver implements Driver
{
    public function key(): string
    {
        return Drivers::MYSQL;
    }

    public function label(): string
    {
        return 'MySQL';
    }

    public function dsn(Credentials $credentials): string
    {
        return sprintf(
            'mysql:host=%s;port=%d;charset=utf8mb4',
            $credentials->host,
            $credentials->port,
        );
    }

    public function pdoOptions(): array
    {
        return [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5,
        ];
    }

    public function quote(string $identifier): string
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    public function defaultSchema(?string $catalog): string
    {
        return (string) $catalog;
    }

    public function defaultEngine(): string
    {
        return 'InnoDB';
    }

    public function types(): array
    {
        return [
            'int', 'int unsigned', 'bigint', 'bigint unsigned', 'smallint', 'tinyint(1)',
            'decimal(10,2)', 'float', 'double',
            'char(36)', 'varchar(190)', 'varchar(255)', 'text', 'mediumtext', 'longtext',
            'date', 'datetime', 'timestamp', 'time', 'year', 'json', 'blob',
        ];
    }

    public function capabilities(): Capabilities
    {
        return Capabilities::mysql();
    }

    public function introspector(PDO $pdo): Introspector
    {
        return new MySqlIntrospector($pdo);
    }

    public function ddl(): Ddl
    {
        return new MySqlDdl();
    }

    public function version(PDO $pdo): string
    {
        $version = $pdo->query('SELECT VERSION()')->fetchColumn();

        return is_string($version) ? $version : '';
    }

    public function tableDetails(PDO $pdo, string $schema, string $table): array
    {
        $statement = $pdo->prepare('SHOW TABLE STATUS FROM ' . $this->quote($schema) . ' WHERE Name = ?');
        $statement->execute([$table]);
        $row = $statement->fetch();

        if (!is_array($row)) {
            return [];
        }

        return array_filter([
            'Engine' => (string) ($row['Engine'] ?? ''),
            'Collation' => (string) ($row['Collation'] ?? ''),
            'Row format' => (string) ($row['Row_format'] ?? ''),
            'Auto increment' => (string) ($row['Auto_increment'] ?? ''),
            'Created' => (string) ($row['Create_time'] ?? ''),
            'Updated' => (string) ($row['Update_time'] ?? ''),
            'Comment' => (string) ($row['Comment'] ?? ''),
        ], static fn (string $value): bool => $value !== '');
    }

    public function userAdmin(PDO $pdo): UserAdmin
    {
        return new MySqlUserAdmin($pdo);
    }

    public function serverAdmin(PDO $pdo): ServerAdmin
    {
        return new MySqlServerAdmin($pdo);
    }

    public function currentUser(PDO $pdo): string
    {
        $user = $pdo->query('SELECT CURRENT_USER()')->fetchColumn();

        return is_string($user) ? $user : '';
    }
}
