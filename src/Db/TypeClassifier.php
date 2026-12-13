<?php

declare(strict_types=1);

namespace Cobalt\Db;

/**
 * Maps a driver's raw column type to a family the UI can pick a widget for. The raw type
 * is never replaced: DDL is generated from it.
 */
final class TypeClassifier
{
    public const TEXT = 'text';
    public const NUMBER = 'number';
    public const BOOLEAN = 'boolean';
    public const DATE = 'date';
    public const BINARY = 'binary';
    public const ENUM = 'enum';
    public const SET = 'set';
    public const JSON = 'json';
    public const SPATIAL = 'spatial';
    public const OTHER = 'other';

    public function family(string $rawType, string $dataType): string
    {
        $dataType = strtolower($dataType);

        return match (true) {
            $dataType === 'tinyint' && str_starts_with(strtolower($rawType), 'tinyint(1)') => self::BOOLEAN,
            $dataType === 'boolean' => self::BOOLEAN,
            in_array($dataType, ['tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint', 'decimal', 'numeric', 'float', 'double', 'real', 'bit', 'money', 'smallserial', 'serial', 'bigserial'], true) => self::NUMBER,
            in_array($dataType, ['date', 'datetime', 'timestamp', 'time', 'year', 'timestamp without time zone', 'timestamp with time zone', 'time without time zone', 'time with time zone', 'interval'], true) => self::DATE,
            in_array($dataType, ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'character', 'character varying', 'name', 'uuid'], true) => self::TEXT,
            in_array($dataType, ['binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob', 'bytea'], true) => self::BINARY,
            $dataType === 'enum' => self::ENUM,
            $dataType === 'set' => self::SET,
            in_array($dataType, ['json', 'jsonb'], true) => self::JSON,
            in_array($dataType, ['geometry', 'point', 'linestring', 'polygon', 'multipoint', 'multilinestring', 'multipolygon', 'geometrycollection'], true) => self::SPATIAL,
            default => self::OTHER,
        };
    }
}
