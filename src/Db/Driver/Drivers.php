<?php

declare(strict_types=1);

namespace Cobalt\Db\Driver;

final class Drivers
{
    public const MYSQL = 'mysql';
    public const PGSQL = 'pgsql';

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return [self::MYSQL, self::PGSQL];
    }

    public static function for(?string $key): Driver
    {
        return match ($key) {
            self::PGSQL => new PostgresDriver(),
            default => new MySqlDriver(),
        };
    }
}
