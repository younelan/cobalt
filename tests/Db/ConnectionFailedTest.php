<?php

declare(strict_types=1);

namespace Cobalt\Tests\Db;

use Cobalt\Db\ConnectionFailed;
use PDOException;
use PHPUnit\Framework\TestCase;

final class ConnectionFailedTest extends TestCase
{
    public function testAccessDeniedByDriverCode(): void
    {
        $failed = ConnectionFailed::fromError('28000', 1045, 'Access denied');

        self::assertSame(ConnectionFailed::INVALID_CREDENTIALS, $failed->reason);
    }

    public function testAccessDeniedBySqlState(): void
    {
        self::assertSame(
            ConnectionFailed::INVALID_CREDENTIALS,
            ConnectionFailed::fromError('28000', 0, 'Access denied')->reason,
        );
    }

    public function testSocketAuthRejectionIsInvalidCredentials(): void
    {
        self::assertSame(
            ConnectionFailed::INVALID_CREDENTIALS,
            ConnectionFailed::fromError('HY000', 1698, 'Access denied')->reason,
        );
    }

    public function testUnreachableServer(): void
    {
        self::assertSame(ConnectionFailed::UNREACHABLE, ConnectionFailed::fromError('HY000', 2002, 'No such file')->reason);
        self::assertSame(ConnectionFailed::UNREACHABLE, ConnectionFailed::fromError('HY000', 2003, 'Connection refused')->reason);
    }

    public function testHostNotAllowed(): void
    {
        self::assertSame(ConnectionFailed::HOST_NOT_ALLOWED, ConnectionFailed::fromError('HY000', 1130, 'Host not allowed')->reason);
    }

    public function testUnknownCodeFallsBack(): void
    {
        self::assertSame(ConnectionFailed::UNKNOWN, ConnectionFailed::fromError('HY000', 1049, 'Unknown database')->reason);
    }

    public function testFromPdoUsesErrorInfo(): void
    {
        $exception = new PDOException('SQLSTATE[28000] Access denied');
        $exception->errorInfo = ['28000', 1045, 'Access denied for user'];

        self::assertSame(ConnectionFailed::INVALID_CREDENTIALS, ConnectionFailed::fromPdo($exception)->reason);
    }

    public function testEveryReasonHasAMessageKey(): void
    {
        foreach ([1045, 2003, 1130, 1049] as $code) {
            self::assertNotSame('', ConnectionFailed::fromError('HY000', $code, 'x')->messageKey());
        }
    }
}
