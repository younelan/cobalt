<?php

declare(strict_types=1);

namespace Cobalt\Tests\Integration;

use Cobalt\Db\ConnectionFailed;
use Cobalt\Db\Credentials;
use Cobalt\Db\ServerConnection;
use PHPUnit\Framework\TestCase;

/**
 * Runs against a real MySQL. Override the target with COBALT_TEST_HOST, COBALT_TEST_PORT,
 * COBALT_TEST_USER and COBALT_TEST_PASSWORD when the defaults do not apply.
 */
final class ServerConnectionTest extends TestCase
{
    public function testReadsServerInfo(): void
    {
        $server = $this->open();

        self::assertNotSame('', $server->version());
        self::assertStringContainsString($this->user(), $server->currentUser());
    }

    public function testListsSystemDatabases(): void
    {
        $names = array_column($this->open()->databases(), 'name');

        self::assertContains('information_schema', $names);
        self::assertContains('mysql', $names);
    }

    public function testDatabaseRowsCarryTableCounts(): void
    {
        $mysql = null;

        foreach ($this->open()->databases() as $database) {
            if ($database['name'] === 'mysql') {
                $mysql = $database;
            }
        }

        self::assertNotNull($mysql);
        self::assertGreaterThan(0, $mysql['tables']);
    }

    public function testWrongPasswordIsReportedAsInvalidCredentials(): void
    {
        try {
            ServerConnection::open(new Credentials($this->host(), $this->port(), $this->user(), 'definitely-not-the-password'));
            self::fail('Expected the connection to fail');
        } catch (ConnectionFailed $failed) {
            self::assertSame(ConnectionFailed::INVALID_CREDENTIALS, $failed->reason);
        }
    }

    public function testClosedPortIsReportedAsUnreachable(): void
    {
        try {
            ServerConnection::open(new Credentials('127.0.0.1', 3399, 'root', ''));
            self::fail('Expected the connection to fail');
        } catch (ConnectionFailed $failed) {
            self::assertSame(ConnectionFailed::UNREACHABLE, $failed->reason);
        }
    }

    private function open(): ServerConnection
    {
        try {
            return ServerConnection::open(
                new Credentials($this->host(), $this->port(), $this->user(), $this->password()),
            );
        } catch (ConnectionFailed $failed) {
            self::markTestSkipped('No MySQL for integration tests: ' . $failed->getMessage());
        }
    }

    private function host(): string
    {
        return (string) (getenv('COBALT_TEST_HOST') ?: '127.0.0.1');
    }

    private function port(): int
    {
        return (int) (getenv('COBALT_TEST_PORT') ?: 3306);
    }

    private function user(): string
    {
        return (string) (getenv('COBALT_TEST_USER') ?: 'root');
    }

    private function password(): string
    {
        return (string) (getenv('COBALT_TEST_PASSWORD') ?: '');
    }
}
