<?php

declare(strict_types=1);

namespace Cobalt\Db\Users;

/**
 * Explicit privileges held by an account. Owners' implicit rights and PUBLIC grants are not
 * included: this represents the ACL entries that can be edited.
 */
final class AccountPrivileges
{
    /**
     * @param array<string, bool> $global
     * @param array<string, array<string, bool>> $databases
     * @param array<string, array<string, bool>> $schemas
     * @param list<array{database: string, schema: ?string, table: string, privileges: array<string, bool>}> $tables
     * @param list<array{database: string, schema: ?string, table: string, column: string, privileges: array<string, bool>}> $columns
     * @param list<array{role: string, admin: bool, default: bool}> $roles
     */
    public function __construct(
        public readonly array $global,
        public readonly array $databases,
        public readonly array $schemas,
        public readonly array $tables,
        public readonly array $columns,
        public readonly array $roles,
    ) {
    }

    /**
     * @return array<string, bool>
     */
    public function tablePrivileges(string $database, ?string $schema, string $table): array
    {
        foreach ($this->tables as $entry) {
            if ($entry['database'] === $database && $entry['schema'] === $schema && $entry['table'] === $table) {
                return $entry['privileges'];
            }
        }

        return [];
    }

    /**
     * @return array<string, bool>
     */
    public function schemaPrivileges(string $schema): array
    {
        return $this->schemas[$schema] ?? [];
    }

    /**
     * @return array<string, bool>
     */
    public function databasePrivileges(string $database): array
    {
        return $this->databases[$database] ?? [];
    }
}
