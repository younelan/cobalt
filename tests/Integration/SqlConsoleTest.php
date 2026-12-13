<?php

declare(strict_types=1);

namespace Cobalt\Tests\Integration;

use Cobalt\App;
use Cobalt\Db\ConnectionFailed;
use Cobalt\Db\Credentials;
use Cobalt\Db\ServerConnection;
use Cobalt\Db\Sql\SqlRunner;
use Cobalt\Http\Request;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class SqlConsoleTest extends TestCase
{
    private ?PDO $pdo = null;
    private string $database = '';

    protected function setUp(): void
    {
        $this->database = 'cobalt_test_' . bin2hex(random_bytes(4));

        try {
            $this->pdo = new PDO(
                sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $this->host(), $this->port()),
                $this->user(),
                $this->password(),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
            ServerConnection::open($this->credentials());
        } catch (PDOException|ConnectionFailed $e) {
            self::markTestSkipped('No MySQL for integration tests: ' . $e->getMessage());
        }

        $this->pdo->exec('CREATE DATABASE `' . $this->database . '` CHARACTER SET utf8mb4');
        $this->pdo->exec('USE `' . $this->database . '`');
        $this->pdo->exec('CREATE TABLE customers (id INT NOT NULL AUTO_INCREMENT, email VARCHAR(190) NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB');
        $this->pdo->exec("INSERT INTO customers (email) VALUES ('a@example.com'), ('b@example.com')");

        $_SESSION = ['cobalt_credentials' => $this->credentials()->toSession(), '_csrf' => 'tok'];
        $_COOKIE = [];
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null && $this->database !== '') {
            $this->pdo->exec('DROP DATABASE IF EXISTS `' . $this->database . '`');
        }
    }

    public function testSelectReturnsColumnsAndRows(): void
    {
        $result = $this->runner()->run('SELECT id, email FROM customers ORDER BY id');

        self::assertNull($result->error);
        self::assertSame(['id', 'email'], $result->columns);
        self::assertCount(2, $result->rows);
        self::assertSame('a@example.com', $result->rows[0][1]);
        self::assertGreaterThanOrEqual(0.0, $result->durationMs);
    }

    public function testUpdateReportsAffectedRows(): void
    {
        $result = $this->runner()->run("UPDATE customers SET email = 'c@example.com' WHERE email = 'a@example.com'");

        self::assertNull($result->error);
        self::assertFalse($result->hasRows());
        self::assertSame(1, $result->affected);
    }

    public function testSyntaxErrorIsCaptured(): void
    {
        $result = $this->runner()->run('SELECT FROM WHERE');

        self::assertNotNull($result->error);
        self::assertStringContainsString('SQLSTATE', $result->error);
    }

    public function testLargeResultsAreTruncated(): void
    {
        $this->pdo->exec('CREATE TABLE seq (n INT NOT NULL PRIMARY KEY) ENGINE=InnoDB');
        $this->pdo->exec('INSERT INTO seq (n) WITH RECURSIVE c AS (SELECT 1 AS n UNION ALL SELECT n + 1 FROM c WHERE n < 600) SELECT n FROM c');

        $result = $this->runner()->run('SELECT n FROM seq ORDER BY n');

        self::assertTrue($result->truncated);
        self::assertCount(500, $result->rows);
    }

    public function testConsoleRunsAQueryAndKeepsHistory(): void
    {
        $response = $this->app()->handle(Request::create('POST', '/sql', [
            '_token' => 'tok',
            'database' => $this->database,
            'sql' => 'SELECT email FROM customers ORDER BY id',
        ]));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('a@example.com', $response->body());
        self::assertStringContainsString('History', $response->body());
        self::assertStringContainsString('SELECT email FROM customers', $response->body());
        self::assertSame('SELECT email FROM customers ORDER BY id', $_SESSION['sql_history'][0]['sql'] ?? null);
    }

    public function testConsoleReportsAnError(): void
    {
        $response = $this->app()->handle(Request::create('POST', '/sql', [
            '_token' => 'tok',
            'database' => $this->database,
            'sql' => 'SELECT nope FROM missing_table',
        ]));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('missing_table', $response->body());
    }

    public function testEmptyStatementIsRejected(): void
    {
        $response = $this->app()->handle(Request::create('POST', '/sql', ['_token' => 'tok', 'sql' => '   ']));

        self::assertStringContainsString('Enter a statement.', $response->body());
    }

    public function testPrefillFromQueryString(): void
    {
        $response = $this->app()->handle(Request::create('GET', '/sql?sql=' . rawurlencode('SELECT 1')));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('SELECT 1', $response->body());
    }

    private function runner(): SqlRunner
    {
        $server = ServerConnection::open($this->credentials());
        $server->pdo()->exec('USE `' . $this->database . '`');

        return new SqlRunner($server->pdo());
    }

    private function app(): App
    {
        /** @var array<string, mixed> $config */
        $config = require dirname(__DIR__, 2) . '/config/config.php';
        $config['debug'] = true;

        /** @var callable(Request, array<string, mixed>): App $factory */
        $factory = require dirname(__DIR__, 2) . '/src/bootstrap.php';

        return $factory(Request::create('GET', '/'), $config);
    }

    private function credentials(): Credentials
    {
        return new Credentials($this->host(), $this->port(), $this->user(), $this->password());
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
