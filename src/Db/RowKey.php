<?php

declare(strict_types=1);

namespace Cobalt\Db;

/**
 * Opaque, URL-safe encoding of a row's primary key values. Values never reach SQL without
 * being matched against the introspected primary key again.
 */
final class RowKey
{
    /**
     * @param array<string, string|int|float|null> $values
     */
    public static function encode(array $values): string
    {
        $json = json_encode($values, JSON_THROW_ON_ERROR);

        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /**
     * @return array<string, string|int|float|null>|null
     */
    public static function decode(string $encoded): ?array
    {
        if ($encoded === '' || preg_match('/^[A-Za-z0-9_-]+$/', $encoded) !== 1) {
            return null;
        }

        $json = base64_decode(strtr($encoded, '-_', '+/'), true);

        if ($json === false) {
            return null;
        }

        $values = json_decode($json, true);

        if (!is_array($values) || $values === []) {
            return null;
        }

        foreach ($values as $value) {
            if (!is_string($value) && !is_int($value) && !is_float($value) && $value !== null) {
                return null;
            }
        }

        /** @var array<string, string|int|float|null> $values */
        return $values;
    }
}
