<?php

declare(strict_types=1);

namespace Cobalt\Db\Users;

interface UserAdmin
{
    /**
     * @return list<array{name: string, host: ?string, role: bool, attributes: array<string, bool>}>
     */
    public function users(): array;

    /**
     * @return array<string, string>
     */
    public function accountInfo(string $name, ?string $host): array;

    /**
     * Explicit privileges; schema/table/column scopes belong to $database when the engine needs
     * a connection per database (PostgreSQL).
     */
    public function privileges(string $name, ?string $host, ?string $database = null): AccountPrivileges;

    /**
     * @return list<string>
     */
    public function globalPrivileges(): array;

    /**
     * @return list<string>
     */
    public function databasePrivileges(): array;

    /**
     * @return list<string>
     */
    public function schemaPrivileges(): array;

    /**
     * @return list<string>
     */
    public function tablePrivileges(): array;

    /**
     * @return list<string>
     */
    public function columnPrivileges(): array;

    /**
     * @return list<string>
     */
    public function databases(): array;

    public function create(string $name, ?string $host, string $password): void;

    public function createRole(string $name, ?string $host): void;

    public function rename(string $name, ?string $host, string $newName, ?string $newHost): void;

    /**
     * Objects this account owns (PostgreSQL); empty when ownership is not an account concept.
     *
     * @return array<string, list<string>>
     */
    public function ownedObjects(string $name, ?string $host): array;

    public function drop(string $name, ?string $host): void;

    /**
     * Remove every explicit privilege this account holds in the current database. Used before a
     * PostgreSQL role drop, which otherwise refuses because of remaining grants.
     */
    public function revokeAll(string $name, ?string $host): void;

    public function changePassword(string $name, ?string $host, string $password): void;

    /**
     * @param array<string, mixed> $settings
     */
    public function updateAccount(string $name, ?string $host, array $settings): void;

    public function grant(string $name, ?string $host, PrivilegeTarget $target, string $privilege): void;

    public function revoke(string $name, ?string $host, PrivilegeTarget $target, string $privilege): void;

    public function grantRole(string $name, ?string $host, string $role, bool $admin = false): void;

    public function revokeRole(string $name, ?string $host, string $role): void;

    public function revokeRoleAdmin(string $name, ?string $host, string $role): void;

    public function setDefaultRole(string $name, ?string $host, ?string $role): void;

    /**
     * Role-level configuration parameters (PostgreSQL ALTER ROLE ... SET).
     *
     * @return list<array{parameter: string, value: string}>
     */
    public function settings(string $name, ?string $host): array;

    public function setSetting(string $name, ?string $host, string $parameter, string $value): void;

    public function resetSetting(string $name, ?string $host, string $parameter): void;

    /**
     * Default privileges applied to future objects created by this role.
     *
     * @return list<array{schema: ?string, object: string, grantee: string, privileges: list<string>}>
     */
    public function defaultPrivileges(string $name, ?string $host): array;

    public function grantDefault(string $name, ?string $host, ?string $schema, string $object, string $grantee, string $privilege): void;

    public function revokeDefault(string $name, ?string $host, ?string $schema, string $object, string $grantee, string $privilege): void;

    public function label(string $name, ?string $host): string;
}
