<?php

declare(strict_types=1);

namespace Cobalt\Db\Users;

/**
 * What a privilege applies to.
 */
final class PrivilegeTarget
{
    public const GLOBAL = 'global';
    public const DATABASE = 'database';
    public const SCHEMA = 'schema';
    public const TABLE = 'table';
    public const COLUMN = 'column';

    public function __construct(
        public readonly string $scope,
        public readonly ?string $database = null,
        public readonly ?string $schema = null,
        public readonly ?string $table = null,
        public readonly ?string $column = null,
    ) {
    }

    public static function global(): self
    {
        return new self(self::GLOBAL);
    }

    public static function database(string $database): self
    {
        return new self(self::DATABASE, $database);
    }

    public static function schema(string $schema, ?string $database = null): self
    {
        return new self(self::SCHEMA, $database, $schema);
    }

    public static function table(string $database, ?string $schema, string $table): self
    {
        return new self(self::TABLE, $database, $schema, $table);
    }

    public static function column(string $database, ?string $schema, string $table, string $column): self
    {
        return new self(self::COLUMN, $database, $schema, $table, $column);
    }
}
