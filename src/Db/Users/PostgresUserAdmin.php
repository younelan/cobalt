<?php

declare(strict_types=1);

namespace Cobalt\Db\Users;

use PDO;
use RuntimeException;
use Throwable;

/**
 * PostgreSQL roles. Privileges are read from the ACL arrays (aclexplode), so they are the explicit
 * grants that can be edited; ownership and PUBLIC grants remain outside this view.
 */
final class PostgresUserAdmin implements UserAdmin
{
    private const GLOBAL_ATTRIBUTES = ['LOGIN', 'SUPERUSER', 'CREATEDB', 'CREATEROLE', 'INHERIT', 'REPLICATION', 'BYPASSRLS'];

    private const DATABASE_PRIVILEGES = ['CONNECT', 'CREATE', 'TEMPORARY'];

    private const SCHEMA_PRIVILEGES = ['USAGE', 'CREATE'];

    private const TABLE_PRIVILEGES = ['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'TRUNCATE', 'REFERENCES', 'TRIGGER'];

    private const COLUMN_PRIVILEGES = ['SELECT', 'INSERT', 'UPDATE', 'REFERENCES'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function users(): array
    {
        $rows = $this->pdo->query(
            "SELECT rolname, rolcanlogin, rolsuper, rolcreatedb, rolcreaterole, rolinherit, rolreplication, rolbypassrls
             FROM pg_roles WHERE rolname NOT LIKE 'pg\\_%' ORDER BY rolname",
        )->fetchAll();

        return array_values(array_map(fn (array $row): array => [
            'name' => (string) $row['rolname'],
            'host' => null,
            'role' => $this->yesNo($row['rolcanlogin']) !== 'yes',
            'attributes' => $this->attributeMap($row),
        ], $rows));
    }

    public function accountInfo(string $name, ?string $host): array
    {
        $row = $this->roleRow($name);

        if ($row === null) {
            return [];
        }

        return [
            'Login' => $this->yesNo($row['rolcanlogin']),
            'Superuser' => $this->yesNo($row['rolsuper']),
            'Create databases' => $this->yesNo($row['rolcreatedb']),
            'Create roles' => $this->yesNo($row['rolcreaterole']),
            'Inherit privileges' => $this->yesNo($row['rolinherit']),
            'Replication' => $this->yesNo($row['rolreplication']),
            'Bypass RLS' => $this->yesNo($row['rolbypassrls']),
            'Connection limit' => (string) $row['rolconnlimit'],
            'Password valid until' => (string) ($row['rolvaliduntil'] ?? 'infinity'),
        ];
    }

    public function privileges(string $name, ?string $host, ?string $database = null): AccountPrivileges
    {
        $role = $this->roleRow($name);

        if ($role === null) {
            throw new RuntimeException('Unknown role: ' . $name);
        }

        $oid = (int) $role['oid'];
        $global = $this->attributeMap($role);
        $global = array_combine(self::GLOBAL_ATTRIBUTES, array_map(
            static fn (string $attribute): bool => (bool) ($global[$attribute] ?? false),
            self::GLOBAL_ATTRIBUTES,
        ));

        $databases = [];

        foreach ($this->databases() as $catalog) {
            $databases[$catalog] = array_fill_keys(self::DATABASE_PRIVILEGES, false);
        }

        $statement = $this->pdo->prepare(
            'SELECT d.datname, a.privilege_type
             FROM pg_database d CROSS JOIN LATERAL aclexplode(d.datacl) a
             WHERE a.grantee = ?',
        );
        $statement->execute([$oid]);

        foreach ($statement->fetchAll() as $row) {
            $databaseName = (string) $row['datname'];
            $privilege = strtoupper((string) $row['privilege_type']);

            if (isset($databases[$databaseName][$privilege])) {
                $databases[$databaseName][$privilege] = true;
            }
        }

        $schemas = [];
        $statement = $this->pdo->query(
            "SELECT nspname FROM pg_namespace
             WHERE nspname NOT LIKE 'pg\\_%' AND nspname <> 'information_schema'
             ORDER BY nspname",
        );

        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $schemaName) {
            $schemas[(string) $schemaName] = array_fill_keys(self::SCHEMA_PRIVILEGES, false);
        }

        $statement = $this->pdo->prepare(
            "SELECT n.nspname, a.privilege_type
             FROM pg_namespace n CROSS JOIN LATERAL aclexplode(n.nspacl) a
             WHERE a.grantee = ? AND n.nspname NOT LIKE 'pg\\_%' AND n.nspname <> 'information_schema'",
        );
        $statement->execute([$oid]);

        foreach ($statement->fetchAll() as $row) {
            $schemaName = (string) $row['nspname'];
            $privilege = strtoupper((string) $row['privilege_type']);
            $schemas[$schemaName] ??= array_fill_keys(self::SCHEMA_PRIVILEGES, false);

            if (isset($schemas[$schemaName][$privilege])) {
                $schemas[$schemaName][$privilege] = true;
            }
        }

        $tables = [];
        $tableNames = $this->pdo->query(
            "SELECT n.nspname, c.relname FROM pg_class c
             JOIN pg_namespace n ON n.oid = c.relnamespace
             WHERE c.relkind IN ('r', 'p', 'v', 'm', 'f')
               AND n.nspname NOT LIKE 'pg\\_%' AND n.nspname <> 'information_schema'
             ORDER BY n.nspname, c.relname",
        )->fetchAll();

        foreach ($tableNames as $row) {
            $tables[(string) $row['nspname'] . "\0" . (string) $row['relname']] = [
                'database' => (string) ($database ?? $this->currentDatabase()),
                'schema' => (string) $row['nspname'],
                'table' => (string) $row['relname'],
                'privileges' => array_fill_keys(self::TABLE_PRIVILEGES, false),
            ];
        }

        $statement = $this->pdo->prepare(
            "SELECT n.nspname, c.relname, a.privilege_type
             FROM pg_class c
             JOIN pg_namespace n ON n.oid = c.relnamespace
             CROSS JOIN LATERAL aclexplode(c.relacl) a
             WHERE a.grantee = ? AND c.relkind IN ('r', 'p', 'v', 'm', 'f')
               AND n.nspname NOT LIKE 'pg\\_%' AND n.nspname <> 'information_schema'",
        );
        $statement->execute([$oid]);

        foreach ($statement->fetchAll() as $row) {
            $key = (string) $row['nspname'] . "\0" . (string) $row['relname'];
            $privilege = strtoupper((string) $row['privilege_type']);

            if (isset($tables[$key]) && isset($tables[$key]['privileges'][$privilege])) {
                $tables[$key]['privileges'][$privilege] = true;
            }
        }

        $columns = [];
        $statement = $this->pdo->prepare(
            "SELECT n.nspname, c.relname, att.attname, a.privilege_type
             FROM pg_attribute att
             JOIN pg_class c ON c.oid = att.attrelid
             JOIN pg_namespace n ON n.oid = c.relnamespace
             CROSS JOIN LATERAL aclexplode(att.attacl) a
             WHERE a.grantee = ? AND att.attacl IS NOT NULL AND att.attnum > 0
               AND c.relkind IN ('r', 'p', 'v', 'm', 'f')
               AND n.nspname NOT LIKE 'pg\\_%' AND n.nspname <> 'information_schema'",
        );
        $statement->execute([$oid]);
        $grouped = [];

        foreach ($statement->fetchAll() as $row) {
            $key = (string) $row['nspname'] . "\0" . (string) $row['relname'] . "\0" . (string) $row['attname'];
            $grouped[$key] ??= [
                'database' => (string) ($database ?? $this->currentDatabase()),
                'schema' => (string) $row['nspname'],
                'table' => (string) $row['relname'],
                'column' => (string) $row['attname'],
                'privileges' => array_fill_keys(self::COLUMN_PRIVILEGES, false),
            ];
            $privilege = strtoupper((string) $row['privilege_type']);

            if (isset($grouped[$key]['privileges'][$privilege])) {
                $grouped[$key]['privileges'][$privilege] = true;
            }
        }

        $columns = array_values($grouped);

        return new AccountPrivileges(
            $global,
            $databases,
            $schemas,
            array_values($tables),
            $columns,
            $this->roles($name),
        );
    }

    public function globalPrivileges(): array
    {
        return self::GLOBAL_ATTRIBUTES;
    }

    public function databasePrivileges(): array
    {
        return self::DATABASE_PRIVILEGES;
    }

    public function schemaPrivileges(): array
    {
        return self::SCHEMA_PRIVILEGES;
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
        return array_map('strval', $this->pdo->query(
            'SELECT datname FROM pg_database WHERE datallowconn AND NOT datistemplate ORDER BY datname',
        )->fetchAll(PDO::FETCH_COLUMN));
    }

    public function createRole(string $name, ?string $host): void
    {
        $this->pdo->exec('CREATE ROLE ' . $this->identifier($name) . ' NOLOGIN');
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

    public function rename(string $name, ?string $host, string $newName, ?string $newHost): void
    {
        $this->pdo->exec(sprintf(
            'ALTER ROLE %s RENAME TO %s',
            $this->identifier($name),
            $this->identifier($newName),
        ));
    }

    public function ownedObjects(string $name, ?string $host): array
    {
        $statement = $this->pdo->prepare('SELECT oid FROM pg_roles WHERE rolname = ?');
        $statement->execute([$name]);
        $oid = (int) $statement->fetchColumn();

        if ($oid === 0) {
            return [];
        }

        $databases = $this->pdo->prepare('SELECT datname FROM pg_database WHERE datdba = ? ORDER BY datname');
        $databases->execute([$oid]);

        $schemas = $this->pdo->prepare(
            "SELECT nspname FROM pg_namespace
             WHERE nspowner = ? AND nspname NOT LIKE 'pg\\_%' AND nspname <> 'information_schema'
             ORDER BY nspname",
        );
        $schemas->execute([$oid]);

        $tables = $this->pdo->prepare(
            "SELECT n.nspname || '.' || c.relname AS name
             FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
             WHERE c.relowner = ? AND c.relkind IN ('r', 'p', 'v', 'm', 'f')
               AND n.nspname NOT LIKE 'pg\\_%' AND n.nspname <> 'information_schema'
             ORDER BY 1",
        );
        $tables->execute([$oid]);

        return [
            'Databases' => array_map('strval', $databases->fetchAll(PDO::FETCH_COLUMN)),
            'Schemas' => array_map('strval', $schemas->fetchAll(PDO::FETCH_COLUMN)),
            'Tables' => array_map('strval', $tables->fetchAll(PDO::FETCH_COLUMN)),
        ];
    }

    public function drop(string $name, ?string $host): void
    {
        if ($this->roleOid($name) === 0) {
            return;
        }

        $privileges = $this->privileges($name, null);
        $this->pdo->beginTransaction();

        try {
            $this->revokeExplicit($name, $privileges);
            $this->pdo->exec('DROP ROLE IF EXISTS ' . $this->identifier($name));
            $this->pdo->commit();
        } catch (Throwable $failed) {
            $this->pdo->rollBack();

            throw $failed;
        }
    }

    public function revokeAll(string $name, ?string $host): void
    {
        if ($this->roleOid($name) === 0) {
            return;
        }

        $privileges = $this->privileges($name, null);
        $this->pdo->beginTransaction();

        try {
            $this->revokeExplicit($name, $privileges);
            $this->pdo->commit();
        } catch (Throwable $failed) {
            $this->pdo->rollBack();

            throw $failed;
        }
    }

    /**
     * Revoke database, schema, table and column grants in the current database.
     */
    private function revokeExplicit(string $name, AccountPrivileges $privileges): void
    {
        foreach ($privileges->databases as $database => $matrix) {
            $granted = array_keys(array_filter($matrix));

            if ($granted !== []) {
                $this->pdo->exec(sprintf(
                    'REVOKE %s ON DATABASE %s FROM %s',
                    implode(', ', $granted),
                    $this->identifier($database),
                    $this->identifier($name),
                ));
            }
        }

        foreach ($privileges->schemas as $schema => $matrix) {
            $granted = array_keys(array_filter($matrix));

            if ($granted !== []) {
                $this->pdo->exec(sprintf(
                    'REVOKE %s ON SCHEMA %s FROM %s',
                    implode(', ', $granted),
                    $this->identifier($schema),
                    $this->identifier($name),
                ));
            }
        }

        foreach ($privileges->tables as $entry) {
            $granted = array_keys(array_filter($entry['privileges']));

            if ($granted !== []) {
                $this->pdo->exec(sprintf(
                    'REVOKE %s ON TABLE %s.%s FROM %s',
                    implode(', ', $granted),
                    $this->identifier((string) $entry['schema']),
                    $this->identifier($entry['table']),
                    $this->identifier($name),
                ));
            }
        }

        foreach ($privileges->columns as $entry) {
            $granted = array_keys(array_filter($entry['privileges']));

            if ($granted !== []) {
                $this->pdo->exec(sprintf(
                    'REVOKE %s (%s) ON TABLE %s.%s FROM %s',
                    implode(', ', $granted),
                    $this->identifier($entry['column']),
                    $this->identifier((string) $entry['schema']),
                    $this->identifier($entry['table']),
                    $this->identifier($name),
                ));
            }
        }
    }

    public function changePassword(string $name, ?string $host, string $password): void
    {
        if (strlen($password) < 8) {
            throw new RuntimeException('Passwords must be at least 8 characters.');
        }

        $this->pdo->exec('ALTER ROLE ' . $this->identifier($name) . ' PASSWORD ' . $this->pdo->quote($password));
    }

    public function updateAccount(string $name, ?string $host, array $settings): void
    {
        $clauses = [];

        foreach (self::GLOBAL_ATTRIBUTES as $attribute) {
            $key = strtolower($attribute);

            if (array_key_exists($key, $settings)) {
                $clauses[] = ((bool) $settings[$key]) ? $attribute : 'NO' . $attribute;
            }
        }

        if (array_key_exists('connlimit', $settings)) {
            $clauses[] = 'CONNECTION LIMIT ' . max(-1, (int) $settings['connlimit']);
        }

        if (array_key_exists('valid_until', $settings)) {
            $value = trim((string) $settings['valid_until']);
            $clauses[] = "VALID UNTIL " . ($value === '' ? "'infinity'" : $this->pdo->quote($value));
        }

        if ($clauses === []) {
            throw new RuntimeException('Nothing to update.');
        }

        $this->pdo->exec(sprintf(
            'ALTER ROLE %s WITH %s',
            $this->identifier($name),
            implode(' ', $clauses),
        ));
    }

    public function grant(string $name, ?string $host, PrivilegeTarget $target, string $privilege): void
    {
        $this->executePrivilege('GRANT', $name, $target, $privilege);
    }

    public function revoke(string $name, ?string $host, PrivilegeTarget $target, string $privilege): void
    {
        $this->executePrivilege('REVOKE', $name, $target, $privilege);
    }

    public function grantRole(string $name, ?string $host, string $role, bool $admin = false): void
    {
        $this->pdo->exec(sprintf(
            'GRANT %s TO %s%s',
            $this->identifier($role),
            $this->identifier($name),
            $admin ? ' WITH ADMIN OPTION' : '',
        ));
    }

    public function revokeRole(string $name, ?string $host, string $role): void
    {
        $this->pdo->exec(sprintf('REVOKE %s FROM %s', $this->identifier($role), $this->identifier($name)));
    }

    public function revokeRoleAdmin(string $name, ?string $host, string $role): void
    {
        $this->pdo->exec(sprintf(
            'REVOKE ADMIN OPTION FOR %s FROM %s',
            $this->identifier($role),
            $this->identifier($name),
        ));
    }

    public function setDefaultRole(string $name, ?string $host, ?string $role): void
    {
        throw new RuntimeException('PostgreSQL has no default-role setting; use SET ROLE.');
    }

    public function settings(string $name, ?string $host): array
    {
        $oid = $this->roleOid($name);

        if ($oid === 0) {
            return [];
        }

        $statement = $this->pdo->prepare(
            'SELECT unnest(setconfig) AS setting FROM pg_db_role_setting WHERE setrole = ? AND setdatabase = 0',
        );
        $statement->execute([$oid]);
        $settings = [];

        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $entry) {
            $entry = (string) $entry;
            $position = strpos($entry, '=');
            $parameter = $position === false ? $entry : substr($entry, 0, $position);
            $value = $position === false ? '' : substr($entry, $position + 1);
            $settings[] = [
                'parameter' => $parameter,
                'value' => trim($value, '"'),
            ];
        }

        return $settings;
    }

    public function setSetting(string $name, ?string $host, string $parameter, string $value): void
    {
        $this->pdo->exec(sprintf(
            'ALTER ROLE %s SET %s = %s',
            $this->identifier($name),
            $parameter,
            $this->pdo->quote($value),
        ));
    }

    public function resetSetting(string $name, ?string $host, string $parameter): void
    {
        $this->pdo->exec(sprintf('ALTER ROLE %s RESET %s', $this->identifier($name), $parameter));
    }

    public function defaultPrivileges(string $name, ?string $host): array
    {
        $oid = $this->roleOid($name);

        if ($oid === 0) {
            return [];
        }

        $statement = $this->pdo->prepare(
            "SELECT n.nspname, d.defaclobjtype, COALESCE(g.rolname, 'PUBLIC') AS grantee, a.privilege_type
             FROM pg_default_acl d
             LEFT JOIN pg_namespace n ON n.oid = d.defaclnamespace
             CROSS JOIN LATERAL aclexplode(d.defaclacl) a
             LEFT JOIN pg_roles g ON g.oid = a.grantee
             WHERE d.defaclrole = ? AND a.grantee <> d.defaclrole",
        );
        $statement->execute([$oid]);
        $objects = ['r' => 'TABLES', 'S' => 'SEQUENCES', 'f' => 'FUNCTIONS', 'T' => 'TYPES', 'n' => 'SCHEMAS'];
        $grouped = [];

        foreach ($statement->fetchAll() as $row) {
            $object = $objects[(string) $row['defaclobjtype']] ?? (string) $row['defaclobjtype'];
            $grantee = (string) $row['grantee'];
            $key = ($row['nspname'] === null ? '' : (string) $row['nspname']) . " " . $object . " " . $grantee;
            $grouped[$key] ??= [
                'schema' => $row['nspname'] === null ? null : (string) $row['nspname'],
                'object' => $object,
                'grantee' => $grantee,
                'privileges' => [],
            ];
            $grouped[$key]['privileges'][] = strtoupper((string) $row['privilege_type']);
        }

        return array_values($grouped);
    }

    public function grantDefault(string $name, ?string $host, ?string $schema, string $object, string $grantee, string $privilege): void
    {
        $this->executeDefault('GRANT', $name, $schema, $object, $grantee, $privilege);
    }

    public function revokeDefault(string $name, ?string $host, ?string $schema, string $object, string $grantee, string $privilege): void
    {
        $this->executeDefault('REVOKE', $name, $schema, $object, $grantee, $privilege);
    }

    public function label(string $name, ?string $host): string
    {
        return $name;
    }

    /**
     * @return list<array{role: string, admin: bool, default: bool}>
     */
    private function roles(string $name): array
    {
        $statement = $this->pdo->prepare(
            'SELECT r.rolname, m.admin_option FROM pg_auth_members m
             JOIN pg_roles r ON r.oid = m.roleid
             JOIN pg_roles member ON member.oid = m.member
             WHERE member.rolname = ? ORDER BY r.rolname',
        );
        $statement->execute([$name]);

        return array_map(fn (array $row): array => [
            'role' => (string) $row['rolname'],
            'admin' => $this->yesNo($row['admin_option']) === 'yes',
            'default' => false,
        ], $statement->fetchAll());
    }

    private function executeDefault(string $command, string $name, ?string $schema, string $object, string $grantee, string $privilege): void
    {
        $object = strtoupper($object);
        $privilege = strtoupper($privilege);

        if (!in_array($object, ['TABLES', 'SEQUENCES', 'FUNCTIONS', 'ROUTINES', 'TYPES', 'SCHEMAS'], true)) {
            throw new RuntimeException('Unknown default-privilege object type: ' . $object);
        }

        $sql = sprintf(
            'ALTER DEFAULT PRIVILEGES FOR ROLE %s%s %s %s ON %s %s %s',
            $this->identifier($name),
            $schema === null || $schema === '' ? '' : ' IN SCHEMA ' . $this->identifier($schema),
            $command,
            $privilege,
            $object,
            $command === 'GRANT' ? 'TO' : 'FROM',
            strtoupper($grantee) === 'PUBLIC' ? 'PUBLIC' : $this->identifier($grantee),
        );

        $this->pdo->exec($sql);
    }

    private function roleOid(string $name): int
    {
        $statement = $this->pdo->prepare('SELECT oid FROM pg_roles WHERE rolname = ?');
        $statement->execute([$name]);

        return (int) $statement->fetchColumn();
    }

    private function executePrivilege(string $command, string $name, PrivilegeTarget $target, string $privilege): void
    {
        $privilege = strtoupper($privilege);

        if ($target->scope === PrivilegeTarget::GLOBAL) {
            if (!in_array($privilege, self::GLOBAL_ATTRIBUTES, true)) {
                throw new RuntimeException('Unknown role attribute: ' . $privilege);
            }

            $this->pdo->exec(sprintf(
                'ALTER ROLE %s WITH %s',
                $this->identifier($name),
                $command === 'GRANT' ? $privilege : 'NO' . $privilege,
            ));

            return;
        }

        $allowed = match ($target->scope) {
            PrivilegeTarget::DATABASE => self::DATABASE_PRIVILEGES,
            PrivilegeTarget::SCHEMA => self::SCHEMA_PRIVILEGES,
            PrivilegeTarget::TABLE => self::TABLE_PRIVILEGES,
            PrivilegeTarget::COLUMN => self::COLUMN_PRIVILEGES,
            default => [],
        };

        if (!in_array($privilege, $allowed, true)) {
            throw new RuntimeException('Unknown privilege for this scope: ' . $privilege);
        }

        $role = $this->identifier($name);
        $verb = $command === 'GRANT' ? 'TO' : 'FROM';
        $sql = match ($target->scope) {
            PrivilegeTarget::DATABASE => sprintf(
                '%s %s ON DATABASE %s %s %s',
                $command,
                $privilege,
                $this->identifier((string) $target->database),
                $verb,
                $role,
            ),
            PrivilegeTarget::SCHEMA => sprintf(
                '%s %s ON SCHEMA %s %s %s',
                $command,
                $privilege,
                $this->identifier((string) $target->schema),
                $verb,
                $role,
            ),
            PrivilegeTarget::TABLE => sprintf(
                '%s %s ON TABLE %s.%s %s %s',
                $command,
                $privilege,
                $this->identifier((string) $target->schema),
                $this->identifier((string) $target->table),
                $verb,
                $role,
            ),
            PrivilegeTarget::COLUMN => sprintf(
                '%s %s (%s) ON TABLE %s.%s %s %s',
                $command,
                $privilege,
                $this->identifier((string) $target->column),
                $this->identifier((string) $target->schema),
                $this->identifier((string) $target->table),
                $verb,
                $role,
            ),
        };

        $this->pdo->exec($sql);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function roleRow(string $name): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM pg_roles WHERE rolname = ?');
        $statement->execute([$name]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, bool>
     */
    private function attributeMap(array $row): array
    {
        return [
            'LOGIN' => $this->yesNo($row['rolcanlogin']) === 'yes',
            'SUPERUSER' => $this->yesNo($row['rolsuper']) === 'yes',
            'CREATEDB' => $this->yesNo($row['rolcreatedb']) === 'yes',
            'CREATEROLE' => $this->yesNo($row['rolcreaterole']) === 'yes',
            'INHERIT' => $this->yesNo($row['rolinherit']) === 'yes',
            'REPLICATION' => $this->yesNo($row['rolreplication']) === 'yes',
            'BYPASSRLS' => $this->yesNo($row['rolbypassrls']) === 'yes',
        ];
    }

    private function yesNo(mixed $value): string
    {
        return $value === true || $value === 1 || $value === '1' || $value === 't' ? 'yes' : 'no';
    }

    private function currentDatabase(): string
    {
        return (string) $this->pdo->query('SELECT current_database()')->fetchColumn();
    }

    private function identifier(string $name): string
    {
        return '"' . str_replace('"', '""', $name) . '"';
    }
}
