<?php

declare(strict_types=1);

namespace Cobalt\Db;

use PDOException;
use RuntimeException;

/**
 * A failed connection with a reason the UI can explain, instead of a SQLSTATE string.
 */
final class ConnectionFailed extends RuntimeException
{
    public const INVALID_CREDENTIALS = 'invalid_credentials';
    public const UNREACHABLE = 'unreachable';
    public const HOST_NOT_ALLOWED = 'host_not_allowed';
    public const UNKNOWN = 'unknown';
    public const UNKNOWN_DATABASE = 'unknown_database';
    public const SUSPENDED = 'suspended';
    public const WEB_DISABLED = 'web_disabled';

    private function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function webDisabled(): self
    {
        return new self(
            self::WEB_DISABLED,
            'PostgreSQL connections are disabled in the browser. Use MySQL, or fix PHP and enable postgres_in_web.',
        );
    }

    public static function suspended(): self
    {
        return new self(
            self::SUSPENDED,
            'PostgreSQL was disabled after crashing PHP on connect. Use MySQL, fix PHP (reinstall or php-fpm), then retry.',
        );
    }

    public static function fromPdo(PDOException $e): self
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        if (in_array($sqlState, ['28P01'], true)) {
            return new self(self::INVALID_CREDENTIALS, $e->getMessage());
        }

        if ($sqlState === '3D000') {
            return new self(self::UNKNOWN_DATABASE, $e->getMessage());
        }

        if (in_array($sqlState, ['08006', '08001', '08003', '57P03', '08004'], true)) {
            return new self(self::UNREACHABLE, $e->getMessage());
        }

        return self::fromError($sqlState, $driverCode, $e->getMessage());
    }

    public static function fromError(string $sqlState, int $driverCode, string $message): self
    {
        $reason = match (true) {
            in_array($driverCode, [1045, 1698], true), $sqlState === '28000' => self::INVALID_CREDENTIALS,
            in_array($driverCode, [2002, 2003], true) => self::UNREACHABLE,
            $driverCode === 1130 => self::HOST_NOT_ALLOWED,
            default => self::UNKNOWN,
        };

        return new self($reason, $message);
    }

    /**
     * Translation key for this reason.
     */
    public function messageKey(): string
    {
        return match ($this->reason) {
            self::INVALID_CREDENTIALS => 'Access denied. Check the user name and password.',
            self::UNREACHABLE => 'Cannot reach the server. Check the host and port.',
            self::HOST_NOT_ALLOWED => 'This host is not allowed to connect.',
            self::UNKNOWN_DATABASE => 'That database does not exist on this server.',
            self::SUSPENDED => 'PostgreSQL was disabled after crashing PHP on connect. Use MySQL, fix PHP (reinstall or php-fpm), then retry.',
            self::WEB_DISABLED => 'PostgreSQL connections are disabled in the browser. Use MySQL, or fix PHP and enable postgres_in_web.',
            default => 'Connection failed.',
        };
    }
}
