<?php

declare(strict_types=1);

namespace Cobalt\Http;

use RuntimeException;

final class HttpException extends RuntimeException
{
    public function __construct(public readonly int $status, string $message = '')
    {
        parent::__construct($message !== '' ? $message : self::reason($status));
    }

    private static function reason(int $status): string
    {
        return match ($status) {
            400 => 'Bad request',
            403 => 'Forbidden',
            404 => 'Page not found',
            405 => 'Method not allowed',
            419 => 'Page expired',
            500 => 'Server error',
            default => 'Request failed',
        };
    }
}
