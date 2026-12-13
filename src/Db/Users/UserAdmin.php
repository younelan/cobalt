<?php

declare(strict_types=1);

namespace Cobalt\Db\Users;

/**
 * Driver-specific account and grant management. Identifiers and literals are quoted by the
 * implementation; callers validate names but never build SQL.
 */
interface UserAdmin
{
    /**
     * @return list<array{name: string, host: ?string, attributes: array<string, bool>}>
     */
    public function users(): array;

    /**
     * Human-readable grant lines for display.
     *
     * @return list<string>
     */
    public function grants(string $name, ?string $host = null): array;

    public function create(string $name, ?string $host, string $password): void;

    public function drop(string $name, ?string $host): void;

    /**
     * @return list<string>
     */
    public function serverPrivileges(): array;

    /**
     * @return list<string>
     */
    public function databasePrivileges(): array;

    /**
     * @param list<string> $privileges
     */
    public function grantServer(string $name, ?string $host, array $privileges): void;

    /**
     * @param list<string> $privileges
     */
    public function revokeServer(string $name, ?string $host, array $privileges): void;

    /**
     * @param list<string> $privileges
     */
    public function grantDatabase(string $name, ?string $host, string $database, array $privileges): void;

    /**
     * @param list<string> $privileges
     */
    public function revokeDatabase(string $name, ?string $host, string $database, array $privileges): void;

    /**
     * @return array<string, array<string, bool>> database => privilege => granted
     */
    public function databaseMatrix(string $name, ?string $host): array;

    /**
     * @return array<string, bool>
     */
    public function attributes(string $name, ?string $host): array;

    /**
     * @param array<string, bool> $attributes
     */
    public function setAttributes(string $name, ?string $host, array $attributes): void;

    public function label(string $name, ?string $host): string;
}
