<?php

declare(strict_types=1);

namespace Cobalt\Tests\Integration;

use Cobalt\App;
use Cobalt\Db\ConnectionFailed;
use Cobalt\Db\Credentials;
use Cobalt\Db\RowKey;
use Cobalt\Db\ServerConnection;
use Cobalt\Db\Write\RowEditor;
use Cobalt\Db\WriteFailed;
use Cobalt\Http\Request;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class RowCrudTest extends TestCase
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
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
            );
            ServerConnection::open($this->credentials());
        } catch (PDOException|ConnectionFailed $e) {
            self::markTestSkipped('No MySQL for integration tests: ' . $e->getMessage());
        }

        $this->pdo->exec('CREATE DATABASE `' . $this->database . '` CHARACTER SET utf8mb4');
        $this->pdo->exec('USE `' . $this->database . '`');

        foreach ($this->fixtureStatements() as $statement) {
            $this->pdo->exec($statement);
        }

        $_SESSION = ['cobalt_credentials' => $this->credentials()->toSession(), '_csrf' => 'tok'];
        $_COOKIE = [];
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null && $this->database !== '') {
            $this->pdo->exec('DROP DATABASE IF EXISTS `' . $this->database . '`');
        }
    }

    public function testInsertFindUpdateDelete(): void
    {
        $editor = $this->editor('customers');
        $editor->insert(['email' => 'a@x.com', 'name' => 'Alice', 'is_active' => '1']);

        $id = (int) $this->pdo->query("SELECT id FROM customers WHERE email = 'a@x.com'")->fetchColumn();
        $row = $editor->find(['id' => $id]);

        self::assertNotNull($row);
        self::assertSame('a@x.com', $row['email']);

        $editor->update(['id' => $id], ['name' => 'Alicia']);
        self::assertSame('Alicia', $editor->find(['id' => $id])['name']);

        $editor->delete(['id' => $id]);
        self::assertNull($editor->find(['id' => $id]));
    }

    public function testDuplicateValueIsReported(): void
    {
        $editor = $this->editor('customers');
        $editor->insert(['email' => 'dup@x.com', 'is_active' => '1']);

        try {
            $editor->insert(['email' => 'dup@x.com', 'is_active' => '1']);
            self::fail('Expected a duplicate key failure');
        } catch (WriteFailed $failed) {
            self::assertSame(WriteFailed::DUPLICATE, $failed->reason);
        }
    }

    public function testMissingForeignKeyIsReported(): void
    {
        $editor = $this->editor('orders');

        try {
            $editor->insert([
                'customer_id' => '9999',
                'order_no' => 'X-1',
                'total' => '1.00',
                'status' => 'paid',
            ]);
            self::fail('Expected a foreign key failure');
        } catch (WriteFailed $failed) {
            self::assertSame(WriteFailed::FOREIGN_KEY, $failed->reason);
        }
    }

    public function testReferencedRowCannotBeDeleted(): void
    {
        // RESTRICT rather than the fixture's CASCADE, so the delete is rejected instead of cascading.
        $this->pdo->exec('CREATE TABLE parents (id INT NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB');
        $this->pdo->exec(
            'CREATE TABLE children (id INT NOT NULL, parent_id INT NOT NULL, PRIMARY KEY (id),'
            . ' CONSTRAINT fk_children_parent FOREIGN KEY (parent_id) REFERENCES parents (id)) ENGINE=InnoDB',
        );
        $this->pdo->exec('INSERT INTO parents (id) VALUES (1)');
        $this->pdo->exec('INSERT INTO children (id, parent_id) VALUES (10, 1)');

        $server = ServerConnection::open($this->credentials());
        $parents = $server->schema($this->database)->table('parents');
        self::assertNotNull($parents);

        try {
            (new RowEditor($server->pdo(), $parents))->delete(['id' => 1]);
            self::fail('Expected a referenced-row failure');
        } catch (WriteFailed $failed) {
            self::assertSame(WriteFailed::REFERENCED, $failed->reason);
        }
    }

    public function testCreateFormRenders(): void
    {
        $response = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database . '/customers/row/new',
        ));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Insert row', $response->body());
        self::assertStringContainsString('name="email"', $response->body());
        self::assertStringContainsString('Use default', $response->body());
    }

    public function testHtmlRoundTrip(): void
    {
        $base = '/databases/' . $this->database . '/customers';

        $created = $this->app()->handle(Request::create('POST', $base . '/row', [
            '_token' => 'tok',
            'email' => 'web@example.com',
            'name' => 'Web User',
            'is_active' => '1',
            'status' => 'draft',
        ]));

        self::assertSame(302, $created->status());
        self::assertStringContainsString('msg=inserted', (string) ($created->headers()['Location'] ?? ''));

        $id = (int) $this->pdo->query("SELECT id FROM customers WHERE email = 'web@example.com'")->fetchColumn();
        self::assertGreaterThan(0, $id);
        $key = rawurlencode(RowKey::encode(['id' => $id]));

        $edit = $this->app()->handle(Request::create('GET', $base . '/row/' . $key));
        self::assertSame(200, $edit->status());
        self::assertStringContainsString('web@example.com', $edit->body());

        $updated = $this->app()->handle(Request::create('POST', $base . '/row/' . $key, [
            '_token' => 'tok',
            'email' => 'web@example.com',
            'name' => 'Renamed',
            'is_active' => '0',
            'status' => 'paid',
        ]));
        self::assertSame(302, $updated->status());
        self::assertSame(
            'Renamed',
            $this->pdo->query('SELECT name FROM customers WHERE id = ' . $id)->fetchColumn(),
        );

        $confirm = $this->app()->handle(Request::create('GET', $base . '/row/' . $key . '/delete'));
        self::assertSame(200, $confirm->status());
        self::assertStringContainsString('Delete this row?', $confirm->body());

        $deleted = $this->app()->handle(Request::create('POST', $base . '/row/' . $key . '/delete', ['_token' => 'tok']));
        self::assertSame(302, $deleted->status());
        self::assertSame(
            '0',
            (string) $this->pdo->query('SELECT COUNT(*) FROM customers WHERE id = ' . $id)->fetchColumn(),
        );
    }

    public function testDuplicateThroughTheFormExplainsItself(): void
    {
        $this->editor('customers')->insert(['email' => 'taken@example.com', 'is_active' => '1']);

        $response = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/customers/row',
            ['_token' => 'tok', 'email' => 'taken@example.com', 'name' => 'Copy', 'is_active' => '1', 'status' => 'draft'],
        ));

        self::assertSame(422, $response->status());
        self::assertStringContainsString('already exists', $response->body());
    }

    public function testRequiredColumnIsRejectedBeforeTheDatabase(): void
    {
        $response = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/customers/row',
            ['_token' => 'tok', 'email' => '', 'is_active' => '1'],
        ));

        self::assertSame(422, $response->status());
        self::assertStringContainsString('Required', $response->body());
    }

    private function editor(string $table): RowEditor
    {
        $server = ServerConnection::open($this->credentials());
        $model = $server->schema($this->database)->table($table);
        self::assertNotNull($model);

        return new RowEditor($server->pdo(), $model);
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

    /**
     * @return list<string>
     */
    private function fixtureStatements(): array
    {
        $sql = (string) file_get_contents(dirname(__DIR__) . '/fixtures/schema.sql');

        return array_values(array_filter(
            array_map('trim', explode(';', $sql)),
            static fn (string $statement): bool => $statement !== '',
        ));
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
