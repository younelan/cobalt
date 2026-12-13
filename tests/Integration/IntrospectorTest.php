<?php

declare(strict_types=1);

namespace Cobalt\Tests\Integration;

use Cobalt\Db\Credentials;
use Cobalt\Db\MetadataCache;
use Cobalt\Db\ServerConnection;
use Cobalt\Db\TypeClassifier;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * Creates a throwaway database, applies tests/fixtures/schema.sql, introspects it, and drops
 * the database afterwards. Never touches an existing database.
 */
final class IntrospectorTest extends TestCase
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
        } catch (PDOException $e) {
            $this->markTestSkipped('No MySQL for integration tests: ' . $e->getMessage());
        }

        $this->pdo->exec('CREATE DATABASE `' . $this->database . '` CHARACTER SET utf8mb4');
        $this->pdo->exec('USE `' . $this->database . '`');

        foreach ($this->fixtureStatements() as $statement) {
            $this->pdo->exec($statement);
        }
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null && $this->database !== '') {
            $this->pdo->exec('DROP DATABASE IF EXISTS `' . $this->database . '`');
        }
    }

    public function testReadsTablesAndColumnDetails(): void
    {
        $schema = $this->server()->schema($this->database);

        self::assertSame($this->database, $schema->catalog);
        self::assertSame(2, count($schema->tables));

        $customers = $schema->table('customers');
        self::assertNotNull($customers);
        self::assertSame('InnoDB', $customers->engine);

        $id = $customers->column('id');
        self::assertNotNull($id);
        self::assertSame('int unsigned', $id->rawType);
        self::assertSame(TypeClassifier::NUMBER, $id->family);
        self::assertTrue($id->autoIncrement);
        self::assertFalse($id->nullable);

        self::assertSame(TypeClassifier::BOOLEAN, $customers->column('is_active')?->family);
        self::assertSame(TypeClassifier::TEXT, $customers->column('email')?->family);
        self::assertSame(TypeClassifier::DATE, $customers->column('created_at')?->family);
        self::assertSame(TypeClassifier::JSON, $customers->column('profile')?->family);
    }

    public function testCompositePrimaryKeyKeepsColumnOrder(): void
    {
        $orders = $this->server()->schema($this->database)->table('orders');

        self::assertNotNull($orders);
        self::assertSame(
            ['customer_id', 'order_no'],
            array_map(static fn ($column): string => $column->name, $orders->primaryKeyColumns()),
        );
    }

    public function testForeignKeysCarryTheirRules(): void
    {
        $orders = $this->server()->schema($this->database)->table('orders');

        self::assertNotNull($orders);
        self::assertCount(1, $orders->foreignKeys);

        $foreignKey = $orders->foreignKeys[0];
        self::assertSame('fk_orders_customer', $foreignKey->name);
        self::assertSame(['customer_id'], $foreignKey->columns);
        self::assertSame('customers', $foreignKey->referencedTable);
        self::assertSame(['id'], $foreignKey->referencedColumns);
        self::assertSame('CASCADE', $foreignKey->onDelete);
    }

    public function testIndexesAreGroupedWithTheirParts(): void
    {
        $customers = $this->server()->schema($this->database)->table('customers');
        $orders = $this->server()->schema($this->database)->table('orders');

        self::assertNotNull($customers);
        self::assertNotNull($orders);

        $unique = null;

        foreach ($customers->indexes as $index) {
            if ($index->name === 'uniq_email') {
                $unique = $index;
            }
        }

        self::assertNotNull($unique);
        self::assertTrue($unique->unique);
        self::assertSame(['email'], $unique->columnNames());

        $status = null;

        foreach ($orders->indexes as $index) {
            if ($index->name === 'idx_status') {
                $status = $index;
            }
        }

        self::assertNotNull($status);
        self::assertFalse($status->unique);
        self::assertSame(['status'], $status->columnNames());
    }

    public function testEnumValuesAreVisibleInTheRawType(): void
    {
        $status = $this->server()->schema($this->database)->table('orders')?->column('status');

        self::assertNotNull($status);
        self::assertSame(TypeClassifier::ENUM, $status->family);
        self::assertSame("enum('draft','paid','cancelled')", $status->rawType);
    }

    public function testMetadataCacheRoundTripsTheModel(): void
    {
        $directory = sys_get_temp_dir() . '/cobalt-meta-' . bin2hex(random_bytes(4));
        $cache = new MetadataCache($directory, ttl: 60);
        $server = ServerConnection::open($this->credentials(), $cache);

        $first = $server->schema($this->database);
        $second = (ServerConnection::open($this->credentials(), $cache))->schema($this->database);

        self::assertSame($this->database, $second->catalog);
        self::assertSame(
            array_map(static fn ($table): string => $table->name, $first->tables),
            array_map(static fn ($table): string => $table->name, $second->tables),
        );

        $cache->forget(sprintf('schema|%s|%d|%s|%s', $this->host(), $this->port(), $this->database, $server->version()));
    }

    /**
     * @return list<string>
     */
    private function fixtureStatements(): array
    {
        $sql = (string) file_get_contents(dirname(__DIR__) . '/fixtures/schema.sql');
        $statements = array_map('trim', explode(';', $sql));

        return array_values(array_filter($statements, static fn (string $statement): bool => $statement !== ''));
    }

    private function server(): ServerConnection
    {
        return ServerConnection::open($this->credentials());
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
