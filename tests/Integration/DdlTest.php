<?php

declare(strict_types=1);

namespace Cobalt\Tests\Integration;

use Cobalt\App;
use Cobalt\Db\ConnectionFailed;
use Cobalt\Db\Credentials;
use Cobalt\Db\ServerConnection;
use Cobalt\Http\Request;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * Drives the DDL screens: preview builds statements, apply runs them, and the result is
 * introspected back. Every test database is dropped afterwards.
 */
final class DdlTest extends TestCase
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

        $_SESSION = ['cobalt_credentials' => $this->credentials()->toSession(), '_csrf' => 'tok'];
        $_COOKIE = [];
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null && $this->database !== '') {
            $this->pdo->exec('DROP DATABASE IF EXISTS `' . $this->database . '`');
        }
    }

    public function testCreateTablePreviewThenApply(): void
    {
        $preview = $this->preview([
            'op' => 'create_table',
            'name' => 'widgets',
            'columns' => [
                ['name' => 'id', 'type' => 'int', 'primary' => '1', 'auto_increment' => '1'],
                ['name' => 'label', 'type' => 'varchar(190)', 'nullable' => '1'],
            ],
        ]);

        self::assertSame(200, $preview->status());
        self::assertStringContainsString('CREATE TABLE `' . $this->database . '`.`widgets`', $preview->body());
        self::assertStringContainsString('PRIMARY KEY (`id`)', $preview->body());

        $apply = $this->apply($this->token($preview->body()));
        self::assertSame(302, $apply->status());

        $table = $this->schema()->table('widgets');
        self::assertNotNull($table);
        self::assertCount(2, $table->columns);
        self::assertTrue($table->column('id')?->autoIncrement);
        self::assertSame(['id'], $table->primaryIndex()?->columnNames());
    }

    public function testCreateTableValidationIsShownBeforeAnySql(): void
    {
        $preview = $this->preview([
            'op' => 'create_table',
            'name' => 'empty_table',
            'columns' => [['name' => '', 'type' => 'int']],
        ]);

        self::assertSame(422, $preview->status());
        self::assertStringContainsString('at least one column', $preview->body());
    }

    public function testAddModifyAndDropColumn(): void
    {
        $this->createWidgets();

        $add = $this->preview([
            'op' => 'add_column',
            'table' => 'widgets',
            'name' => 'note',
            'type' => 'text',
            'nullable' => '1',
        ]);
        self::assertStringContainsString('ADD COLUMN `note` text NULL', $add->body());
        self::assertSame(302, $this->apply($this->token($add->body()))->status());
        self::assertNotNull($this->schema()->table('widgets')?->column('note'));

        $modify = $this->preview([
            'op' => 'modify_column',
            'table' => 'widgets',
            'column' => 'label',
            'name' => 'label',
            'type' => 'varchar(255)',
            'nullable' => '1',
        ]);
        self::assertStringContainsString('MODIFY COLUMN `label` varchar(255) NULL', $modify->body());
        self::assertSame(302, $this->apply($this->token($modify->body()))->status());
        self::assertSame('varchar(255)', $this->schema()->table('widgets')?->column('label')?->rawType);

        $drop = $this->preview([
            'op' => 'drop_column',
            'table' => 'widgets',
            'column' => 'note',
        ]);
        self::assertStringContainsString('DROP COLUMN `note`', $drop->body());
        self::assertStringContainsString('destructive', $drop->body());
        self::assertSame(302, $this->apply($this->token($drop->body()))->status());
        self::assertNull($this->schema()->table('widgets')?->column('note'));
    }

    public function testAddAndDropIndex(): void
    {
        $this->createWidgets();

        $add = $this->preview([
            'op' => 'add_index',
            'table' => 'widgets',
            'name' => 'idx_label',
            'columns' => 'label',
            'unique' => '1',
        ]);
        self::assertStringContainsString('ADD UNIQUE KEY `idx_label` (`label`)', $add->body());
        self::assertSame(302, $this->apply($this->token($add->body()))->status());

        $table = $this->schema()->table('widgets');
        self::assertNotNull($table);
        $found = false;

        foreach ($table->indexes as $index) {
            if ($index->name === 'idx_label' && $index->unique) {
                $found = true;
            }
        }

        self::assertTrue($found);

        $drop = $this->preview(['op' => 'drop_index', 'table' => 'widgets', 'index' => 'idx_label']);
        self::assertStringContainsString('DROP INDEX `idx_label`', $drop->body());
        self::assertSame(302, $this->apply($this->token($drop->body()))->status());
    }

    public function testAddAndDropForeignKey(): void
    {
        $this->createWidgets();
        $this->pdo->exec('USE `' . $this->database . '`');
        $this->pdo->exec('CREATE TABLE parents (id INT NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB');
        $this->pdo->exec('ALTER TABLE widgets ADD COLUMN parent_id INT NULL');

        $add = $this->preview([
            'op' => 'add_foreign_key',
            'table' => 'widgets',
            'name' => 'fk_widgets_parent',
            'columns' => 'parent_id',
            'reference' => $this->database . '.parents',
            'referenced_columns' => 'id',
            'on_delete' => 'CASCADE',
            'on_update' => 'RESTRICT',
        ]);
        self::assertStringContainsString('ADD CONSTRAINT `fk_widgets_parent` FOREIGN KEY (`parent_id`)', $add->body());
        self::assertSame(302, $this->apply($this->token($add->body()))->status());

        $table = $this->schema()->table('widgets');
        self::assertNotNull($table);
        self::assertCount(1, $table->foreignKeys);
        self::assertSame('parents', $table->foreignKeys[0]->referencedTable);

        $drop = $this->preview([
            'op' => 'drop_foreign_key',
            'table' => 'widgets',
            'foreign_key' => 'fk_widgets_parent',
        ]);
        self::assertSame(302, $this->apply($this->token($drop->body()))->status());
        self::assertCount(0, $this->schema()->table('widgets')?->foreignKeys ?? []);
    }

    public function testApplyRejectsAnUnknownToken(): void
    {
        $response = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/apply',
            ['_token' => 'tok', 'token' => 'nope'],
        ));

        self::assertSame(404, $response->status());
    }

    public function testCreateFormRenders(): void
    {
        $response = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database . '/table/new',
        ));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Create table', $response->body());
        self::assertStringContainsString('columns[0][name]', $response->body());
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function preview(array $fields): \Cobalt\Http\Response
    {
        return $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/preview',
            ['_token' => 'tok', 'back' => '/databases/' . $this->database, ...$fields],
        ));
    }

    private function apply(string $token): \Cobalt\Http\Response
    {
        return $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/apply',
            ['_token' => 'tok', 'token' => $token],
        ));
    }

    private function token(string $html): string
    {
        self::assertSame(1, preg_match('/name="token" value="([^"]+)"/', $html, $matches));

        return $matches[1];
    }

    private function createWidgets(): void
    {
        $this->pdo->exec('USE `' . $this->database . '`');
        $this->pdo->exec(
            'CREATE TABLE widgets (id INT NOT NULL AUTO_INCREMENT, label VARCHAR(190) NULL, PRIMARY KEY (id)) ENGINE=InnoDB',
        );
    }

    private function schema(): \Cobalt\Db\Schema\Schema
    {
        return ServerConnection::open($this->credentials())->schema($this->database);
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
