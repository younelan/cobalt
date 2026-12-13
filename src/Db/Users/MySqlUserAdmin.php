<?php

declare(strict_types=1);

namespace Cobalt\Db\Users;

use PDO;
use RuntimeException;
use Throwable;

/**
 * MySQL accounts from the mysql.* system tables. Privileges are read from the grant tables
 * (not parsed from SHOW GRANTS), so the checkboxes reflect what is actually stored.
 */
final class MySqlUserAdmin implements UserAdmin
{
    private const GLOBAL_COLUMNS = [
        'SELECT' => 'Select_priv',
        'INSERT' => 'Insert_priv',
        'UPDATE' => 'Update_priv',
        'DELETE' => 'Delete_priv',
        'CREATE' => 'Create_priv',
        'DROP' => 'Drop_priv',
        'RELOAD' => 'Reload_priv',
        'SHUTDOWN' => 'Shutdown_priv',
        'PROCESS' => 'Process_priv',
        'FILE' => 'File_priv',
        'REFERENCES' => 'References_priv',
        'INDEX' => 'Index_priv',
        'ALTER' => 'Alter_priv',
        'SHOW DATABASES' => 'Show_db_priv',
        'SUPER' => 'Super_priv',
        'CREATE TEMPORARY TABLES' => 'Create_tmp_table_priv',
        'LOCK TABLES' => 'Lock_tables_priv',
        'EXECUTE' => 'Execute_priv',
        'REPLICATION SLAVE' => 'Repl_slave_priv',
        'REPLICATION CLIENT' => 'Repl_client_priv',
        'CREATE VIEW' => 'Create_view_priv',
        'SHOW VIEW' => 'Show_view_priv',
        'CREATE ROUTINE' => 'Create_routine_priv',
        'ALTER ROUTINE' => 'Alter_routine_priv',
        'CREATE USER' => 'Create_user_priv',
        'EVENT' => 'Event_priv',
        'TRIGGER' => 'Trigger_priv',
        'CREATE TABLESPACE' => 'Create_tablespace_priv',
        'CREATE ROLE' => 'Create_role_priv',
        'DROP ROLE' => 'Drop_role_priv',
    ];

    private const DATABASE_COLUMNS = [
        'SELECT' => 'Select_priv',
        'INSERT' => 'Insert_priv',
        'UPDATE' => 'Update_priv',
        'DELETE' => 'Delete_priv',
        'CREATE' => 'Create_priv',
        'DROP' => 'Drop_priv',
        'GRANT OPTION' => 'Grant_priv',
        'REFERENCES' => 'References_priv',
        'INDEX' => 'Index_priv',
        'ALTER' => 'Alter_priv',
        'CREATE TEMPORARY TABLES' => 'Create_tmp_table_priv',
        'LOCK TABLES' => 'Lock_tables_priv',
        'CREATE VIEW' => 'Create_view_priv',
        'SHOW VIEW' => 'Show_view_priv',
        'CREATE ROUTINE' => 'Create_routine_priv',
        'ALTER ROUTINE' => 'Alter_routine_priv',
        'EXECUTE' => 'Execute_priv',
        'EVENT' => 'Event_priv',
        'TRIGGER' => 'Trigger_priv',
    ];

    private const TABLE_SET_MAP = [
        'Select' => 'SELECT',
        'Insert' => 'INSERT',
        'Update' => 'UPDATE',
        'Delete' => 'DELETE',
        'Create' => 'CREATE',
        'Drop' => 'DROP',
        'Grant' => 'GRANT OPTION',
        'References' => 'REFERENCES',
        'Index' => 'INDEX',
        'Alter' => 'ALTER',
        'Create View' => 'CREATE VIEW',
        'Show view' => 'SHOW VIEW',
        'Trigger' => 'TRIGGER',
    ];

    private const TABLE_PRIVILEGES = [
        'SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'DROP', 'GRANT OPTION',
        'REFERENCES', 'INDEX', 'ALTER', 'CREATE VIEW', 'SHOW VIEW', 'TRIGGER',
    ];

    private const COLUMN_PRIVILEGES = ['SELECT', 'INSERT', 'UPDATE', 'REFERENCES'];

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

    public function accountInfo(string $name, ?string $host): array
    {
        $row = $this->userRow($name, $host);

        if ($row === null) {
            return [];
        }

        return [
            'Account locked' => (string) $row['account_locked'],
            'Password expired' => (string) $row['password_expired'],
            'Password lifetime' => (int) $row['password_lifetime'] === 0 ? 'default' : (string) $row['password_lifetime'] . ' days',
            'SSL' => (string) ($row['ssl_type'] ?: 'none'),
            'Max queries/hour' => (string) $row['max_questions'],
            'Max updates/hour' => (string) $row['max_updates'],
            'Max connections/hour' => (string) $row['max_connections'],
            'Max user connections' => (string) $row['max_user_connections'],
            'Auth plugin' => (string) $row['plugin'],
        ];
    }

    public function privileges(string $name, ?string $host, ?string $database = null): AccountPrivileges
    {
        $global = array_fill_keys($this->globalPrivileges(), false);
        $row = $this->userRow($name, $host);

        if ($row !== null) {
            foreach (self::GLOBAL_COLUMNS as $label => $column) {
                $global[$label] = (string) ($row[$column] ?? 'N') === 'Y';
            }

            foreach ($this->dynamicGlobalPrivileges($name, $host) as $privilege) {
                $global[$privilege] = true;
            }

            if ((string) $row['Grant_priv'] === 'Y') {
                $global['GRANT OPTION'] = true;
            }
        }

        $databases = [];

        foreach ($this->databases() as $catalog) {
            $databases[$catalog] = array_fill_keys($this->databasePrivileges(), false);
        }

        $statement = $this->pdo->prepare('SELECT * FROM mysql.db WHERE User = ? AND Host = ?');
        $statement->execute([$name, $host ?? '%']);

        foreach ($statement->fetchAll() as $dbRow) {
            $catalog = (string) $dbRow['Db'];

            foreach (self::DATABASE_COLUMNS as $label => $column) {
                $databases[$catalog][$label] = (string) ($dbRow[$column] ?? 'N') === 'Y';
            }
        }

        $tables = $database !== null ? $this->tables($name, $host, $database) : $this->explicitTables($name, $host);
        $columns = $database !== null ? $this->columns($name, $host, $database) : [];

        return new AccountPrivileges($global, $databases, [], $tables, $columns, $this->roles($name, $host));
    }

    public function globalPrivileges(): array
    {
        $privileges = array_keys(self::GLOBAL_COLUMNS);
        $privileges[] = 'GRANT OPTION';

        try {
            $rows = $this->pdo->query('SHOW PRIVILEGES')->fetchAll();

            foreach ($rows as $row) {
                $label = strtoupper((string) ($row['Privilege'] ?? ''));
                $context = (string) ($row['Context'] ?? '');

                if ($label !== '' && str_contains($context, 'Server') && !in_array($label, $privileges, true)) {
                    $privileges[] = $label;
                }
            }
        } catch (Throwable) {
            // Older servers may not expose dynamic privileges; the static list is enough.
        }

        return $privileges;
    }

    public function databasePrivileges(): array
    {
        return array_keys(self::DATABASE_COLUMNS);
    }

    public function schemaPrivileges(): array
    {
        return [];
    }

    public function tablePrivileges(): array
    {
        return self::TABLE_PRIVILEGES;
    }

    public function columnPrivileges(): array
    {
        return self::COLUMN_PRIVILEGES;
    }

    public function databases(): array
    {
        return array_map('strval', $this->pdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN));
    }

    public function create(string $name, ?string $host, string $password): void
    {
        if (strlen($password) < 8) {
            throw new RuntimeException('Passwords must be at least 8 characters.');
        }

        $this->pdo->exec('CREATE USER ' . $this->account($name, $host) . ' IDENTIFIED BY ' . $this->pdo->quote($password));
    }

    public function rename(string $name, ?string $host, string $newName, ?string $newHost): void
    {
        $this->pdo->exec(sprintf(
            'RENAME USER %s TO %s',
            $this->account($name, $host),
            $this->account($newName, $newHost ?? $host),
        ));
    }

    public function ownedObjects(string $name, ?string $host): array
    {
        return [];
    }

    public function drop(string $name, ?string $host): void
    {
        $this->pdo->exec('DROP USER IF EXISTS ' . $this->account($name, $host));
    }

    public function revokeAll(string $name, ?string $host): void
    {
        // DROP USER removes the account's privileges; nothing to pre-clear.
    }

    public function changePassword(string $name, ?string $host, string $password): void
    {
        if (strlen($password) < 8) {
            throw new RuntimeException('Passwords must be at least 8 characters.');
        }

        $this->pdo->exec('ALTER USER ' . $this->account($name, $host) . ' IDENTIFIED BY ' . $this->pdo->quote($password));
    }

    public function updateAccount(string $name, ?string $host, array $settings): void
    {
        $require = [];
        $with = [];
        $password = [];
        $account = [];

        if (array_key_exists('locked', $settings)) {
            $account[] = ((bool) $settings['locked']) ? 'ACCOUNT LOCK' : 'ACCOUNT UNLOCK';
        }

        if (array_key_exists('password_expire', $settings)) {
            $value = (string) $settings['password_expire'];
            $password[] = match (true) {
                $value === 'never' => 'PASSWORD EXPIRE NEVER',
                $value === 'now' => 'PASSWORD EXPIRE',
                str_starts_with($value, 'interval:') => 'PASSWORD EXPIRE INTERVAL ' . max(1, (int) substr($value, 9)) . ' DAY',
                default => 'PASSWORD EXPIRE DEFAULT',
            };
        }

        $limits = [
            'max_queries' => 'MAX_QUERIES_PER_HOUR',
            'max_updates' => 'MAX_UPDATES_PER_HOUR',
            'max_connections' => 'MAX_CONNECTIONS_PER_HOUR',
            'max_user_connections' => 'MAX_USER_CONNECTIONS',
        ];
        $limitClauses = [];

        foreach ($limits as $key => $keyword) {
            if (array_key_exists($key, $settings)) {
                $limitClauses[] = $keyword . ' ' . max(0, (int) $settings[$key]);
            }
        }

        if ($limitClauses !== []) {
            $with[] = 'WITH ' . implode(' ', $limitClauses);
        }

        if (array_key_exists('require_ssl', $settings)) {
            $require[] = ((bool) $settings['require_ssl']) ? 'REQUIRE SSL' : 'REQUIRE NONE';
        }

        // MySQL requires this order: REQUIRE, WITH resource limits, password, account state.
        $clauses = array_merge($require, $with, $password, $account);

        if ($clauses === []) {
            throw new RuntimeException('Nothing to update.');
        }

        $this->pdo->exec('ALTER USER ' . $this->account($name, $host) . ' ' . implode(' ', $clauses));
    }

    public function grant(string $name, ?string $host, PrivilegeTarget $target, string $privilege): void
    {
        $this->executePrivilege('GRANT', $name, $host, $target, $privilege);
    }

    public function revoke(string $name, ?string $host, PrivilegeTarget $target, string $privilege): void
    {
        $this->executePrivilege('REVOKE', $name, $host, $target, $privilege);
    }

    public function grantRole(string $name, ?string $host, string $role): void
    {
        $this->pdo->exec(sprintf(
            'GRANT %s TO %s',
            $this->role($role),
            $this->account($name, $host),
        ));
    }

    public function revokeRole(string $name, ?string $host, string $role): void
    {
        $this->pdo->exec(sprintf(
            'REVOKE %s FROM %s',
            $this->role($role),
            $this->account($name, $host),
        ));
    }

    public function label(string $name, ?string $host): string
    {
        return $name . '@' . ($host ?? '%');
    }

    /**
     * @return list<array{database: string, schema: ?string, table: string, privileges: array<string, bool>}>
     */
    private function tables(string $name, ?string $host, string $database): array
    {
        $statement = $this->pdo->prepare(
            "SELECT TABLE_NAME FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = ? AND TABLE_TYPE IN ('BASE TABLE', 'VIEW')
             ORDER BY TABLE_NAME",
        );
        $statement->execute([$database]);
        $names = array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN));

        $grants = [];

        foreach ($names as $tableName) {
            $grants[$tableName] = array_fill_keys(self::TABLE_PRIVILEGES, false);
        }

        $statement = $this->pdo->prepare('SELECT * FROM mysql.tables_priv WHERE User = ? AND Host = ? AND Db = ?');
        $statement->execute([$name, $host ?? '%', $database]);

        foreach ($statement->fetchAll() as $row) {
            $tableName = (string) $row['Table_name'];
            $grants[$tableName] ??= array_fill_keys(self::TABLE_PRIVILEGES, false);

            foreach (explode(',', (string) $row['Table_priv']) as $set) {
                $label = self::TABLE_SET_MAP[trim($set)] ?? null;

                if ($label !== null) {
                    $grants[$tableName][$label] = true;
                }
            }
        }

        $tables = [];

        foreach ($grants as $tableName => $privileges) {
            $tables[] = ['database' => $database, 'schema' => null, 'table' => (string) $tableName, 'privileges' => $privileges];
        }

        return $tables;
    }

    /**
     * @return list<array{database: string, schema: ?string, table: string, privileges: array<string, bool>}>
     */
    private function explicitTables(string $name, ?string $host): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM mysql.tables_priv WHERE User = ? AND Host = ? ORDER BY Db, Table_name');
        $statement->execute([$name, $host ?? '%']);
        $tables = [];

        foreach ($statement->fetchAll() as $row) {
            $privileges = array_fill_keys(self::TABLE_PRIVILEGES, false);

            foreach (explode(',', (string) $row['Table_priv']) as $set) {
                $label = self::TABLE_SET_MAP[trim($set)] ?? null;

                if ($label !== null) {
                    $privileges[$label] = true;
                }
            }

            $tables[] = [
                'database' => (string) $row['Db'],
                'schema' => null,
                'table' => (string) $row['Table_name'],
                'privileges' => $privileges,
            ];
        }

        return $tables;
    }

    /**
     * @return list<array{database: string, schema: ?string, table: string, column: string, privileges: array<string, bool>}>
     */
    private function columns(string $name, ?string $host, string $database): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM mysql.columns_priv WHERE User = ? AND Host = ? AND Db = ? ORDER BY Table_name, Column_name');
        $statement->execute([$name, $host ?? '%', $database]);
        $columns = [];

        foreach ($statement->fetchAll() as $row) {
            $privileges = array_fill_keys(self::COLUMN_PRIVILEGES, false);

            foreach (explode(',', (string) $row['Column_priv']) as $set) {
                $label = strtoupper(trim($set));

                if (in_array($label, self::COLUMN_PRIVILEGES, true)) {
                    $privileges[$label] = true;
                }
            }

            $columns[] = [
                'database' => $database,
                'schema' => null,
                'table' => (string) $row['Table_name'],
                'column' => (string) $row['Column_name'],
                'privileges' => $privileges,
            ];
        }

        return $columns;
    }

    /**
     * @return list<string>
     */
    private function roles(string $name, ?string $host): array
    {
        try {
            $statement = $this->pdo->prepare('SELECT FROM_USER, FROM_HOST FROM mysql.role_edges WHERE TO_USER = ? AND TO_HOST = ?');
            $statement->execute([$name, $host ?? '%']);
        } catch (Throwable) {
            return [];
        }

        return array_map(
            static fn (array $row): string => (string) $row['FROM_USER'] . ((string) $row['FROM_HOST'] === '%' ? '' : '@' . $row['FROM_HOST']),
            $statement->fetchAll(),
        );
    }

    /**
     * @return list<string>
     */
    private function dynamicGlobalPrivileges(string $name, ?string $host): array
    {
        try {
            $statement = $this->pdo->prepare('SELECT PRIV FROM mysql.global_grants WHERE USER = ? AND HOST = ?');
            $statement->execute([$name, $host ?? '%']);
        } catch (Throwable) {
            return [];
        }

        return array_map(static fn (array $row): string => strtoupper((string) $row['PRIV']), $statement->fetchAll());
    }

    private function executePrivilege(string $command, string $name, ?string $host, PrivilegeTarget $target, string $privilege): void
    {
        $privilege = strtoupper($privilege);
        $this->assertPrivilege($target, $privilege);

        $account = $this->account($name, $host);
        $on = $this->targetSql($target);

        if ($privilege === 'GRANT OPTION') {
            $sql = $command === 'GRANT'
                ? sprintf('GRANT USAGE ON %s TO %s WITH GRANT OPTION', $on, $account)
                : sprintf('REVOKE GRANT OPTION ON %s FROM %s', $on, $account);
            $this->pdo->exec($sql);

            return;
        }

        if ($target->scope === PrivilegeTarget::COLUMN) {
            $sql = sprintf(
                '%s %s (%s) ON %s %s %s',
                $command,
                $privilege,
                $this->identifier((string) $target->column),
                $this->identifier((string) $target->database) . '.' . $this->identifier((string) $target->table),
                $command === 'GRANT' ? 'TO' : 'FROM',
                $account,
            );

            if ($command === 'GRANT') {
                $sql = sprintf(
                    'GRANT %s (%s) ON %s.%s TO %s',
                    $privilege,
                    $this->identifier((string) $target->column),
                    $this->identifier((string) $target->database),
                    $this->identifier((string) $target->table),
                    $account,
                );
            } else {
                $sql = sprintf(
                    'REVOKE %s (%s) ON %s.%s FROM %s',
                    $privilege,
                    $this->identifier((string) $target->column),
                    $this->identifier((string) $target->database),
                    $this->identifier((string) $target->table),
                    $account,
                );
            }

            $this->pdo->exec($sql);

            return;
        }

        $this->pdo->exec(sprintf(
            '%s %s ON %s %s %s',
            $command,
            $privilege,
            $on,
            $command === 'GRANT' ? 'TO' : 'FROM',
            $account,
        ));
    }

    private function assertPrivilege(PrivilegeTarget $target, string $privilege): void
    {
        $allowed = match ($target->scope) {
            PrivilegeTarget::GLOBAL => $this->globalPrivileges(),
            PrivilegeTarget::DATABASE => $this->databasePrivileges(),
            PrivilegeTarget::TABLE => $this->tablePrivileges(),
            PrivilegeTarget::COLUMN => $this->columnPrivileges(),
            default => [],
        };

        if (!in_array($privilege, $allowed, true)) {
            throw new RuntimeException('Unknown privilege for this scope: ' . $privilege);
        }
    }

    private function targetSql(PrivilegeTarget $target): string
    {
        return match ($target->scope) {
            PrivilegeTarget::GLOBAL => '*.*',
            PrivilegeTarget::DATABASE => $this->identifier((string) $target->database) . '.*',
            PrivilegeTarget::TABLE, PrivilegeTarget::COLUMN => $this->identifier((string) $target->database) . '.' . $this->identifier((string) $target->table),
            default => throw new RuntimeException('Unsupported privilege scope.'),
        };
    }

    /**
     * @return array<string, mixed>|null
     */
    private function userRow(string $name, ?string $host): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM mysql.user WHERE user = ? AND host = ?');
        $statement->execute([$name, $host ?? '%']);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    private function role(string $role): string
    {
        [$name, $host] = array_pad(explode('@', $role, 2), 2, '%');

        return $this->pdo->quote($name) . '@' . $this->pdo->quote($host);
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
