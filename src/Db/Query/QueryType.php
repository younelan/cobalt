<?php

declare(strict_types=1);

namespace Cobalt\Db\Query;

final class QueryType
{
    public const SELECT = 'select';
    public const INSERT = 'insert';
    public const UPDATE = 'update';
    public const DELETE = 'delete';
    public const CONSOLE = 'console';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::SELECT, self::INSERT, self::UPDATE, self::DELETE, self::CONSOLE];
    }

    public static function designable(string $type): bool
    {
        return $type === self::SELECT;
    }
}
