<?php

declare(strict_types=1);

namespace Cobalt\Db;

/**
 * Turns engine error codes into a small set of translated UI messages. The raw driver message
 * is still available for the technical-details disclosure.
 */
final class DatabaseError
{
    public static function key(string $driver, ?string $sqlState, ?string $driverCode, string $message): string
    {
        if ($driver === 'pgsql') {
            return match ($sqlState) {
                '23505' => 'A record with this key already exists.',
                '23503' => 'A referenced record is missing.',
                '23502' => 'A required value is missing.',
                '22001' => 'The value is too long for this column.',
                '42703' => 'Unknown column.',
                '42P01' => 'Unknown table.',
                '42601' => 'There is a syntax error in this statement.',
                '42501' => 'You do not have permission for this operation.',
                '40001', '40P01' => 'A deadlock was detected. Try again.',
                '55P03' => 'The lock wait timed out. Try again.',
                '08001', '08006', '57P01' => 'The database is unreachable.',
                default => 'The database rejected the statement.',
            };
        }

        return match ($driverCode) {
            '1062' => 'A record with this key already exists.',
            '1451', '1452', '1216', '1217' => 'A referenced record is missing.',
            '1048' => 'A required value is missing.',
            '1406' => 'The value is too long for this column.',
            '1054' => 'Unknown column.',
            '1146' => 'Unknown table.',
            '1064' => 'There is a syntax error in this statement.',
            '1045', '1142', '1227' => 'You do not have permission for this operation.',
            '1213' => 'A deadlock was detected. Try again.',
            '1205' => 'The lock wait timed out. Try again.',
            '2002', '2003', '2006' => 'The database is unreachable.',
            default => 'The database rejected the statement.',
        };
    }
}
