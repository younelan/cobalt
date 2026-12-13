<?php

declare(strict_types=1);

namespace Cobalt\Tests\Integration;

use Cobalt\App;
use Cobalt\Db\Compare\SchemaComparator;
use Cobalt\Db\ConnectionFailed;
use Cobalt\Db\Credentials;
use Cobalt\Db\ServerConnection;
use Cobalt\Http\Request;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * Two throwaway databases with known differences; the migration is previewed, applied, and the
 * schemas are compared again to prove convergence.
 */
final class MigrationApplyTest extends TestCase
{
    private ?PDO $pdo = null;
    private string $left = '';
    private string $right = '';

    protected function setUp(): void
    {
        $this->left = 'cobalt_test_left_' . bin2hex(random_bytes(3));
        $this->right = 'cobalt_test_right_' . bin2hex(random_bytes(3));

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

        foreach ([$this->left, $this->right] as $database) {
            $this->pdo->exec('CREATE DATABASE `' . $database . '` CHARACTER SET utf8mb4');
        }

        $this->pdo->exec('USE `' . $this->left . '`');
        $this->pdo->exec('CREATE TABLE customers (id INT NOT NULL, email VARCHAR(190) NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB');
        $this->pdo->exec("CREATE TABLE orders (id INT NOT NULL, customer_id INT NOT NULL, total DECIMAL(10,2) NOT NULL DEFAULT '0.00', PRIMARY KEY (id)) ENGINE=InnoDB");

        $this->pdo->exec('USE `' . $this->right . '`');
        $this->pdo->exec('CREATE TABLE customers (id INT NOT NULL, email VARCHAR(190) NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE orders (id INT NOT NULL, customer_id INT NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE legacy (id INT NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB');

        $_SESSION = ['cobalt_credentials' => $this->credentials()->toSession(), '_csrf' => 'tok'];
        $_COOKIE = [];
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null) {
            foreach ([$this->left, $this->right] as $database) {
                if ($database !== '') {
                    $this->pdo->exec('DROP DATABASE IF EXISTS `' . $database . '`');
                }
            }
        }
    }

    public function testPreviewThenApplyConvergesBothSchemas(): void
    {
        $preview = $this->post('/compare/sql', [
            'left' => $this->left,
            'right' => $this->right,
            'tables' => ['orders', 'legacy'],
        ]);

        self::assertSame(200, $preview->status());
        self::assertStringContainsString('ADD COLUMN `total`', $preview->body());
        self::assertStringContainsString('DROP TABLE', $preview->body());
        self::assertStringContainsString('destructive', $preview->body());

        $token = $this->token($preview->body());
        $apply = $this->post('/compare/apply', ['token' => $token]);

        self::assertSame(302, $apply->status());
        self::assertStringContainsString('msg=applied', (string) ($apply->headers()['Location'] ?? ''));

        $right = $this->schema($this->right);
        self::assertNotNull($right->table('orders')?->column('total'));
        self::assertNull($right->table('legacy'));

        $diff = (new SchemaComparator())->compare($this->schema($this->left), $right);
        $counts = $diff->counts();

        self::assertSame(0, $counts['different']);
        self::assertSame(2, $counts['identical']);
    }

    public function testSelectionIsRequired(): void
    {
        $response = $this->post('/compare/sql', ['left' => $this->left, 'right' => $this->right]);

        self::assertSame(422, $response->status());
        self::assertStringContainsString('Select at least one table', $response->body());
    }

    public function testUnknownTokenIsRejected(): void
    {
        $response = $this->post('/compare/apply', ['token' => 'not-a-token']);

        self::assertSame(404, $response->status());
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function post(string $path, array $fields): \Cobalt\Http\Response
    {
        return $this->app()->handle(Request::create('POST', $path, ['_token' => 'tok', ...$fields]));
    }

    private function token(string $html): string
    {
        self::assertSame(1, preg_match('/name="token" value="([^"]+)"/', $html, $matches));

        return $matches[1];
    }

    private function schema(string $database): \Cobalt\Db\Schema\Schema
    {
        return ServerConnection::open($this->credentials())->schema($database);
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
