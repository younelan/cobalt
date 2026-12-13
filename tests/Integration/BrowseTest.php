<?php

declare(strict_types=1);

namespace Cobalt\Tests\Integration;

use Cobalt\App;
use Cobalt\Db\Browse\TableBrowser;
use Cobalt\Db\ConnectionFailed;
use Cobalt\Db\RowKey;
use Cobalt\Db\Credentials;
use Cobalt\Db\ServerConnection;
use Cobalt\Http\Request;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * A throwaway database with fixture tables and rows. Tests the browser directly and through
 * the HTTP routes in one place.
 */
final class BrowseTest extends TestCase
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

        $this->pdo->exec(<<<'SQL'
            INSERT INTO customers (email, name, is_active, avatar) VALUES
                ('a@example.com', 'Alice', 1, X'DEADBEEF'),
                ('b@example.com', 'Bob', 0, NULL),
                ('c@example.com', NULL, 1, NULL)
            SQL);
        $this->pdo->exec(<<<'SQL'
            INSERT INTO orders (customer_id, order_no, total, status, note) VALUES
                (1, 'A-1', 10.50, 'paid', 'hello'),
                (1, 'A-2', 0.00, 'draft', NULL),
                (2, 'B-1', 5.00, 'cancelled', '')
            SQL);

        $_SESSION = [
            'cobalt_credentials' => $this->credentials()->toSession(),
            '_csrf' => 'tok',
        ];
        $_COOKIE = [];
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null && $this->database !== '') {
            $this->pdo->exec('DROP DATABASE IF EXISTS `' . $this->database . '`');
        }
    }

    public function testCountAndPaging(): void
    {
        $browser = $this->browser('customers');

        self::assertSame(3, $browser->count(null, '', false));

        $firstPage = $browser->rows(2, 0, null, 'asc', null, '', false);
        $secondPage = $browser->rows(2, 2, null, 'asc', null, '', false);

        self::assertCount(2, $firstPage);
        self::assertCount(1, $secondPage);
        self::assertSame('a@example.com', $firstPage[0]['raw']['email']);
        self::assertSame('c@example.com', $secondPage[0]['raw']['email']);
    }

    public function testContainsAndExactFilters(): void
    {
        $browser = $this->browser('customers');

        self::assertSame(1, $browser->count('name', 'lic', false));
        self::assertSame(1, $browser->count('email', 'b@example.com', true));
        self::assertSame(0, $browser->count('email', 'b@example', true));
        self::assertSame(1, $browser->count('email', 'b@example', false));
        self::assertSame(0, $browser->count('email', '%', false));
    }

    public function testSortingDescending(): void
    {
        $rows = $this->browser('customers')->rows(3, 0, 'email', 'desc', null, '', false);

        self::assertSame('c@example.com', $rows[0]['raw']['email']);
    }

    public function testCellsAreFormattedPerFamily(): void
    {
        $rows = $this->browser('customers')->rows(3, 0, null, 'asc', null, '', false);
        // Alice: active true, avatar binary
        self::assertSame('true', $rows[0]['cells'][3]['text']);
        self::assertSame('[binary 4 B]', $rows[0]['cells'][6]['text']);
        // Third row: name is NULL
        self::assertSame('NULL', $rows[2]['cells'][2]['text']);
        self::assertSame('cell--null', $rows[2]['cells'][2]['class']);
    }

    public function testEmptyStringIsDistinctFromNullInOrders(): void
    {
        $rows = $this->browser('orders')->rows(3, 0, null, 'asc', null, '', false);

        self::assertSame("''", $rows[2]['cells'][4]['text']);
        self::assertSame('NULL', $rows[1]['cells'][4]['text']);
    }

    public function testCompositePrimaryKeyTableBrowsesInKeyOrder(): void
    {
        $rows = $this->browser('orders')->rows(3, 0, null, 'asc', null, '', false);

        self::assertSame('1', (string) $rows[0]['raw']['customer_id']);
        self::assertSame('A-1', $rows[0]['raw']['order_no']);
        self::assertSame('1', (string) $rows[1]['raw']['customer_id']);
        self::assertSame('A-2', $rows[1]['raw']['order_no']);
    }

    public function testDatabasePageListsTables(): void
    {
        $response = $this->app()->handle(Request::create('GET', '/databases/' . $this->database));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('customers', $response->body());
        self::assertStringContainsString('orders', $response->body());
    }

    public function testGridPageRendersRows(): void
    {
        $response = $this->app()->handle(Request::create('GET', '/databases/' . $this->database . '/customers'));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('a@example.com', $response->body());
        self::assertStringContainsString('Alice', $response->body());
        self::assertStringContainsString('cell--null', $response->body());
    }

    public function testGridFiltersAndSortsThroughTheUrl(): void
    {
        $response = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database . '/customers?col=email&q=b@example.com&exact=1',
        ));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('b@example.com', $response->body());
        self::assertStringNotContainsString('a@example.com', $response->body());

        $sorted = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database . '/customers?sort=email&dir=desc',
        ));
        $body = $sorted->body();

        self::assertLessThan(strpos($body, 'a@example.com'), strpos($body, 'c@example.com'));
    }

    public function testStructurePageShowsColumnsAndIndexes(): void
    {
        $response = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database . '/customers/structure',
        ));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('int unsigned', $response->body());
        self::assertStringContainsString('uniq_email', $response->body());
        self::assertStringContainsString('auto_increment', $response->body());
    }

    public function testCsvExportStreamsTheTable(): void
    {
        $response = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database . '/customers/export.csv',
        ));

        self::assertSame(200, $response->status());
        ob_start();
        $response->send();
        $csv = (string) ob_get_clean();

        self::assertStringContainsString('email', $csv);
        self::assertStringContainsString('a@example.com', $csv);
    }

    public function testDatabaseCanBeCreatedAndDropped(): void
    {
        $database = 'cobalt_test_admin_' . bin2hex(random_bytes(3));

        $created = $this->app()->handle(Request::create('POST', '/databases/create', [
            '_token' => 'tok',
            'name' => $database,
        ]));

        self::assertSame(302, $created->status());
        self::assertContains($database, ServerConnection::open($this->credentials())->catalogs());

        $confirm = $this->app()->handle(Request::create('GET', '/databases/' . $database . '/drop'));
        self::assertSame(200, $confirm->status());
        self::assertStringContainsString($database, $confirm->body());

        $dropped = $this->app()->handle(Request::create('POST', '/databases/' . $database . '/drop', ['_token' => 'tok']));
        self::assertSame(302, $dropped->status());
        self::assertNotContains($database, ServerConnection::open($this->credentials())->catalogs());
    }

    public function testCsvImportInsertsRowsInOneTransaction(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'cobalt-csv');
        file_put_contents($path, "email,name\nimp1@example.com,Imp One\nimp2@example.com,Imp Two\n");

        $response = $this->app()->handle(new Request(
            'POST',
            '/databases/' . $this->database . '/customers/import',
            '',
            [],
            ['_token' => 'tok'],
            [],
            false,
            ['file' => ['tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => filesize($path)]],
        ));

        unlink($path);

        self::assertSame(200, $response->status());
        self::assertStringContainsString('2 rows imported', $response->body());
        self::assertSame('5', (string) $this->pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn());
    }

    public function testCsvImportRollsBackOnABadRow(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'cobalt-csv');
        file_put_contents($path, "email,name\na@example.com,Duplicate\nfresh@example.com,Fresh\n");

        $response = $this->app()->handle(new Request(
            'POST',
            '/databases/' . $this->database . '/customers/import',
            '',
            [],
            ['_token' => 'tok'],
            [],
            false,
            ['file' => ['tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => filesize($path)]],
        ));

        unlink($path);

        self::assertSame(422, $response->status());
        self::assertStringContainsString('rejected', $response->body());
        self::assertSame('3', (string) $this->pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn());
    }

    public function testInlineCellUpdate(): void
    {
        $key = RowKey::encode(['id' => 1]);

        $response = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/customers/cell',
            [
                '_token' => 'tok',
                'key' => $key,
                'column' => 'name',
                'value' => 'Alicia',
            ],
        ));

        self::assertSame(200, $response->status());
        $data = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($data['ok']);
        self::assertSame('Alicia', $data['text']);
        self::assertSame('Alicia', $this->pdo->query('SELECT name FROM customers WHERE id = 1')->fetchColumn());

        $null = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/customers/cell',
            [
                '_token' => 'tok',
                'key' => $key,
                'column' => 'email',
                'is_null' => '1',
            ],
        ));
        self::assertSame(422, $null->status());
        self::assertFalse(json_decode($null->body(), true, 512, JSON_THROW_ON_ERROR)['ok']);

        $default = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/customers/cell',
            [
                '_token' => 'tok',
                'key' => $key,
                'column' => 'is_active',
                'use_default' => '1',
            ],
        ));
        self::assertSame(200, $default->status());
        self::assertSame('1', (string) $this->pdo->query('SELECT is_active FROM customers WHERE id = 1')->fetchColumn());
    }

    public function testRowDuplicateAndSaveAndContinue(): void
    {
        $this->pdo->exec('CREATE TABLE scratch2 (id INT AUTO_INCREMENT PRIMARY KEY, label VARCHAR(50))');
        $this->pdo->exec("INSERT INTO scratch2 (label) VALUES ('one')");
        $key = RowKey::encode(['id' => 1]);

        $duplicated = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/scratch2/row/' . $key . '/duplicate',
            ['_token' => 'tok'],
        ));
        self::assertSame(302, $duplicated->status());
        self::assertSame('2', (string) $this->pdo->query('SELECT COUNT(*) FROM scratch2')->fetchColumn());

        $saved = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/scratch2/row/' . RowKey::encode(['id' => 1]),
            ['_token' => 'tok', 'label' => 'edited', 'continue' => '1'],
        ));
        self::assertSame(302, $saved->status());
        self::assertStringContainsString('/row/', $saved->headers()['Location']);
        self::assertSame('edited', $this->pdo->query('SELECT label FROM scratch2 WHERE id = 1')->fetchColumn());
    }

    public function testBulkDuplicateAndDelete(): void
    {
        $this->pdo->exec('CREATE TABLE scratch (id INT AUTO_INCREMENT PRIMARY KEY, label VARCHAR(50))');
        $this->pdo->exec("INSERT INTO scratch (label) VALUES ('one'), ('two')");
        $keys = [RowKey::encode(['id' => 1]), RowKey::encode(['id' => 2])];

        $duplicated = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/scratch/rows/duplicate',
            ['_token' => 'tok', 'keys' => $keys],
        ));
        self::assertSame(200, $duplicated->status());
        self::assertSame(2, json_decode($duplicated->body(), true, 512, JSON_THROW_ON_ERROR)['count']);
        self::assertSame('4', (string) $this->pdo->query('SELECT COUNT(*) FROM scratch')->fetchColumn());

        $new = $this->pdo->query('SELECT id FROM scratch WHERE id > 2 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        $newKeys = array_map(static fn ($id): string => RowKey::encode(['id' => (int) $id]), $new);

        $deleted = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/scratch/rows/delete',
            ['_token' => 'tok', 'keys' => $newKeys],
        ));
        self::assertSame(200, $deleted->status());
        self::assertSame('2', (string) $this->pdo->query('SELECT COUNT(*) FROM scratch')->fetchColumn());
    }

    public function testStructurePageShowsTableWorkspace(): void
    {
        $response = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database . '/customers/structure',
        ));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Table details', $response->body());
        self::assertStringContainsString('Table actions', $response->body());
        self::assertStringContainsString('Rename table', $response->body());
        self::assertStringContainsString('PRI', $response->body());
        self::assertStringContainsString('Drop selected', $response->body());
        self::assertStringContainsString('column-select', $response->body());
    }

    public function testAddSeveralColumnsAtOnce(): void
    {
        $this->pdo->exec('CREATE TABLE scratch5 (id INT AUTO_INCREMENT PRIMARY KEY, a VARCHAR(20))');

        $batch = [
            ['name' => 'b', 'type' => 'int', 'nullable' => '1'],
            ['name' => 'c', 'type' => 'varchar(20)', 'nullable' => '1', 'comment' => 'see c'],
            ['name' => 'd', 'type' => 'int', 'nullable' => '1'],
            ['name' => 'e', 'type' => 'int', 'nullable' => '1'],
            ['name' => 'f', 'type' => 'int', 'nullable' => '1'],
        ];

        $preview = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/preview',
            [
                '_token' => 'tok',
                'op' => 'add_columns',
                'table' => 'scratch5',
                'columns' => $batch,
                'position' => '',
                'back' => '/databases/' . $this->database . '/scratch5/structure',
            ],
        ));
        self::assertSame(200, $preview->status());
        self::assertSame(5, substr_count(html_entity_decode($preview->body()), 'ADD COLUMN'));
        self::assertSame(1, preg_match('/name="token" value="([^"]+)"/', $preview->body(), $matches));

        $applied = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/apply',
            ['_token' => 'tok', 'token' => $matches[1]],
        ));
        self::assertSame(302, $applied->status());

        $columns = $this->pdo->query(
            "SELECT column_name FROM information_schema.columns
             WHERE table_schema = '" . $this->database . "' AND table_name = 'scratch5' ORDER BY ordinal_position",
        )->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['id', 'a', 'b', 'c', 'd', 'e', 'f'], $columns);
        self::assertSame(
            'see c',
            $this->pdo->query(
                "SELECT column_comment FROM information_schema.columns
                 WHERE table_schema = '" . $this->database . "' AND table_name = 'scratch5' AND column_name = 'c'",
            )->fetchColumn(),
        );

        $positioned = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/preview',
            [
                '_token' => 'tok',
                'op' => 'add_columns',
                'table' => 'scratch5',
                'columns' => [
                    ['name' => 'first_a', 'type' => 'int', 'nullable' => '1'],
                    ['name' => 'first_b', 'type' => 'int', 'nullable' => '1'],
                ],
                'position' => 'after:id',
                'back' => '/databases/' . $this->database . '/scratch5/structure',
            ],
        ));
        self::assertSame(200, $positioned->status());
        self::assertStringContainsString('AFTER `id`', html_entity_decode($positioned->body()));
        self::assertSame(1, preg_match('/name="token" value="([^"]+)"/', $positioned->body(), $posMatches));

        $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/apply',
            ['_token' => 'tok', 'token' => $posMatches[1]],
        ));

        $ordered = $this->pdo->query(
            "SELECT column_name FROM information_schema.columns
             WHERE table_schema = '" . $this->database . "' AND table_name = 'scratch5' ORDER BY ordinal_position",
        )->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['id', 'first_a', 'first_b', 'a', 'b', 'c', 'd', 'e', 'f'], $ordered);
    }

    public function testTableOptionsColumnMoveAndIndexPicker(): void
    {
        $this->pdo->exec('CREATE TABLE scratch6 (id INT AUTO_INCREMENT PRIMARY KEY, a INT, b INT, c INT)');

        $options = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/preview',
            [
                '_token' => 'tok',
                'op' => 'table_options',
                'table' => 'scratch6',
                'engine' => 'InnoDB',
                'collation' => '',
                'comment' => 'scratch table',
                'back' => '/databases/' . $this->database . '/scratch6/structure',
            ],
        ));
        self::assertSame(200, $options->status());
        self::assertSame(1, preg_match('/name="token" value="([^"]+)"/', $options->body(), $matches));
        $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/apply',
            ['_token' => 'tok', 'token' => $matches[1]],
        ));
        self::assertSame('scratch table', $this->pdo->query(
            "SELECT table_comment FROM information_schema.tables
             WHERE table_schema = '" . $this->database . "' AND table_name = 'scratch6'",
        )->fetchColumn());

        $move = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/preview',
            [
                '_token' => 'tok',
                'op' => 'modify_column',
                'table' => 'scratch6',
                'column' => 'b',
                'type' => 'int',
                'nullable' => '1',
                'position' => 'after:c',
                'back' => '/databases/' . $this->database . '/scratch6/structure',
            ],
        ));
        self::assertSame(200, $move->status());
        self::assertSame(1, preg_match('/name="token" value="([^"]+)"/', $move->body(), $moveMatches));
        $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/apply',
            ['_token' => 'tok', 'token' => $moveMatches[1]],
        ));
        $order = $this->pdo->query(
            "SELECT column_name FROM information_schema.columns
             WHERE table_schema = '" . $this->database . "' AND table_name = 'scratch6' ORDER BY ordinal_position",
        )->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['id', 'a', 'c', 'b'], $order);

        $index = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/preview',
            [
                '_token' => 'tok',
                'op' => 'add_index',
                'table' => 'scratch6',
                'name' => '',
                'columns' => ['a', 'b'],
                'back' => '/databases/' . $this->database . '/scratch6/structure',
            ],
        ));
        self::assertSame(200, $index->status());
        self::assertStringContainsString('idx_scratch6_a_b', html_entity_decode($index->body()));
        self::assertSame(1, preg_match('/name="token" value="([^"]+)"/', $index->body(), $indexMatches));
        $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/apply',
            ['_token' => 'tok', 'token' => $indexMatches[1]],
        ));
        self::assertSame('2', (string) $this->pdo->query(
            "SELECT COUNT(*) FROM information_schema.statistics
             WHERE table_schema = '" . $this->database . "' AND table_name = 'scratch6' AND index_name = 'idx_scratch6_a_b'",
        )->fetchColumn());
    }

    public function testBulkColumnDropAndColumnPosition(): void
    {
        $this->pdo->exec('CREATE TABLE scratch4 (id INT AUTO_INCREMENT PRIMARY KEY, a VARCHAR(20), b VARCHAR(20), c VARCHAR(20))');

        $preview = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/preview',
            [
                '_token' => 'tok',
                'op' => 'drop_columns',
                'table' => 'scratch4',
                'columns' => ['b', 'c'],
                'back' => '/databases/' . $this->database . '/scratch4/structure',
            ],
        ));
        self::assertSame(200, $preview->status());
        self::assertStringContainsString('DROP COLUMN', html_entity_decode($preview->body()));
        self::assertSame(1, preg_match('/name="token" value="([^"]+)"/', $preview->body(), $matches));

        $applied = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/apply',
            ['_token' => 'tok', 'token' => $matches[1]],
        ));
        self::assertSame(302, $applied->status());

        $columns = $this->pdo->query(
            "SELECT column_name FROM information_schema.columns
             WHERE table_schema = '" . $this->database . "' AND table_name = 'scratch4' ORDER BY ordinal_position",
        )->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['id', 'a'], $columns);

        $add = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/preview',
            [
                '_token' => 'tok',
                'op' => 'add_column',
                'table' => 'scratch4',
                'name' => 'mid',
                'type' => 'int',
                'nullable' => '1',
                'position' => 'after:id',
                'back' => '/databases/' . $this->database . '/scratch4/structure',
            ],
        ));
        self::assertSame(200, $add->status());
        self::assertStringContainsString('AFTER `id`', html_entity_decode($add->body()));
        self::assertSame(1, preg_match('/name="token" value="([^"]+)"/', $add->body(), $addMatches));

        $appliedAdd = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/apply',
            ['_token' => 'tok', 'token' => $addMatches[1]],
        ));
        self::assertSame(302, $appliedAdd->status());

        $positions = $this->pdo->query(
            "SELECT column_name FROM information_schema.columns
             WHERE table_schema = '" . $this->database . "' AND table_name = 'scratch4' ORDER BY ordinal_position",
        )->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['id', 'mid', 'a'], $positions);
    }

    public function testTableRenameTruncateAndDrop(): void
    {
        $this->pdo->exec('CREATE TABLE scratch3 (id INT AUTO_INCREMENT PRIMARY KEY, label VARCHAR(50))');
        $this->pdo->exec("INSERT INTO scratch3 (label) VALUES ('one'), ('two')");

        $renamed = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/scratch3/rename',
            ['_token' => 'tok', 'new_name' => 'scratch3_renamed'],
        ));
        self::assertSame(302, $renamed->status());
        self::assertSame('1', (string) $this->pdo->query("SHOW TABLES LIKE 'scratch3_renamed'")->rowCount());

        $truncated = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/scratch3_renamed/truncate',
            ['_token' => 'tok'],
        ));
        self::assertSame(302, $truncated->status());
        self::assertSame('0', (string) $this->pdo->query('SELECT COUNT(*) FROM scratch3_renamed')->fetchColumn());

        $dropped = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/scratch3_renamed/drop',
            ['_token' => 'tok'],
        ));
        self::assertSame(302, $dropped->status());
        self::assertSame('0', (string) $this->pdo->query("SHOW TABLES LIKE 'scratch3_renamed'")->rowCount());
    }

    public function testDiagramShowsTablesAndRelationships(): void
    {
        $response = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database . '/diagram',
        ));

        self::assertSame(200, $response->status());
        $body = $response->body();
        self::assertStringContainsString('Schema diagram', $body);
        self::assertStringContainsString('customers', $body);
        self::assertStringContainsString('orders', $body);
        self::assertStringContainsString('erd-data', $body);
        self::assertStringContainsString('fk_orders_customer', $body);
    }

    public function testDiagramCanDeleteARelationshipAndListsFields(): void
    {
        $this->pdo->exec('CREATE TABLE scratch_parent (id INT PRIMARY KEY)');
        $this->pdo->exec(
            'CREATE TABLE scratch_child (id INT PRIMARY KEY, pid INT, CONSTRAINT fk_child_parent FOREIGN KEY (pid) REFERENCES scratch_parent(id))',
        );

        $page = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database . '/diagram',
        ));
        self::assertSame(200, $page->status());
        self::assertStringContainsString('Delete relationship', $page->body());
        self::assertStringContainsString('fk_child_parent', $page->body());
        self::assertStringContainsString('Fields', $page->body());
        self::assertStringContainsString('scratch_child', $page->body());

        $preview = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/preview',
            [
                '_token' => 'tok',
                'op' => 'drop_foreign_key',
                'table' => 'scratch_child',
                'foreign_key' => 'fk_child_parent',
                'back' => '/databases/' . $this->database . '/diagram',
            ],
        ));
        self::assertSame(200, $preview->status());
        self::assertSame(1, preg_match('/name="token" value="([^"]+)"/', $preview->body(), $matches));
        $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/apply',
            ['_token' => 'tok', 'token' => $matches[1]],
        ));

        self::assertSame('0', (string) $this->pdo->query(
            "SELECT COUNT(*) FROM information_schema.referential_constraints
             WHERE constraint_schema = '" . $this->database . "' AND table_name = 'scratch_child'",
        )->fetchColumn());
    }

    public function testDiagramAddRelationshipGoesThroughPreview(): void
    {
        $this->pdo->exec('CREATE TABLE scratch_parent (id INT PRIMARY KEY)');
        $this->pdo->exec('CREATE TABLE scratch_child (id INT PRIMARY KEY, pid INT)');

        $preview = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/preview',
            [
                '_token' => 'tok',
                'op' => 'add_foreign_key',
                'table' => 'scratch_child',
                'name' => 'fk_child_parent',
                'columns' => 'pid',
                'reference' => $this->database . '.scratch_parent',
                'referenced_columns' => 'id',
                'on_delete' => 'CASCADE',
                'on_update' => 'RESTRICT',
                'back' => '/databases/' . $this->database . '/diagram',
            ],
        ));
        self::assertSame(200, $preview->status());
        self::assertSame(1, preg_match('/name="token" value="([^"]+)"/', $preview->body(), $matches));

        $applied = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/apply',
            ['_token' => 'tok', 'token' => $matches[1]],
        ));
        self::assertSame(302, $applied->status());
        self::assertSame(
            'fk_child_parent',
            (string) $this->pdo->query(
                "SELECT constraint_name FROM information_schema.referential_constraints
                 WHERE constraint_schema = '" . $this->database . "' AND table_name = 'scratch_child'",
            )->fetchColumn(),
        );
    }

    public function testQueryCheckExplainsWithoutRunningDataChanges(): void
    {
        $response = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/query/check',
            [
                '_token' => 'tok',
                'tables' => ['customers' => 'customers'],
                'fields' => [
                    ['table' => 'customers', 'column' => 'email', 'show' => '1'],
                ],
                'limit' => '10',
            ],
        ));
        self::assertSame(200, $response->status());
        $payload = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($payload['ok']);
        self::assertStringContainsString('SELECT', strtoupper($payload['sql']));
        self::assertNotEmpty($payload['rows']);
    }

    public function testQueryWorkspaceStartsWithTypeThenDatabase(): void
    {
        $types = $this->app()->handle(Request::create('GET', '/query'));
        self::assertSame(200, $types->status());
        self::assertStringContainsString('id="qb-types"', $types->body());
        self::assertStringContainsString('query-type-page.js', $types->body());

        $databases = $this->app()->handle(Request::create('GET', '/query/database?type=select'));
        self::assertSame(200, $databases->status());
        self::assertStringContainsString('id="qb-db-grid"', $databases->body());
        self::assertStringContainsString('/query?type=select', $databases->body());
    }

    public function testQueryBuilderPageAndRun(): void
    {
        $page = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database . '/query',
        ));
        self::assertSame(200, $page->status());
        self::assertStringContainsString('Query builder', $page->body());
        self::assertStringContainsString('qb-data', $page->body());
        self::assertStringContainsString('Aggregate', $page->body());
        self::assertStringContainsString('Joins', $page->body());
        self::assertStringContainsString('Saved queries', $page->body());
        self::assertStringContainsString('data-qb-view="design"', $page->body());
        self::assertStringContainsString('data-qb-view="sql"', $page->body());
        self::assertStringContainsString('data-qb-view="datasheet"', $page->body());
        self::assertStringContainsString('id="qb-table-select"', $page->body());

        $build = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/query/build',
            [
                '_token' => 'tok',
                'tables' => ['customers'],
                'fields' => [['table' => 'customers', 'column' => 'email', 'show' => '1']],
                'limit' => 50,
            ],
        ));
        self::assertSame(200, $build->status());
        $built = json_decode($build->body(), true, 512, JSON_THROW_ON_ERROR);
        self::assertStringContainsString('SELECT', $built['sql']);
        self::assertSame(['customers.email'], $built['columns']);

        $parsed = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/query/parse',
            ['_token' => 'tok', 'sql' => $built['sql']],
        ));
        self::assertSame(200, $parsed->status());
        $parsedPayload = json_decode($parsed->body(), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($parsedPayload['ok']);
        self::assertSame(['customers'], $parsedPayload['spec']['tables']);
        self::assertSame('email', $parsedPayload['spec']['fields'][0]['column']);

        $unsupported = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/query/parse',
            ['_token' => 'tok', 'sql' => 'UPDATE customers SET email = \'x\''],
        ));
        self::assertSame(422, $unsupported->status());

        $sqlRun = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/query/run-sql',
            ['_token' => 'tok', 'sql' => 'SELECT email FROM customers ORDER BY id'],
        ));
        self::assertSame(200, $sqlRun->status());
        $sqlPayload = json_decode($sqlRun->body(), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($sqlPayload['ok']);
        self::assertCount(3, $sqlPayload['rows']);
        self::assertCount(1, $sqlPayload['sets']);

        $multiSql = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/query/run-sql',
            ['_token' => 'tok', 'sql' => 'SELECT email FROM customers ORDER BY id; SELECT order_no FROM orders ORDER BY order_no'],
        ));
        self::assertSame(200, $multiSql->status());
        $multiPayload = json_decode($multiSql->body(), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($multiPayload['ok'], $multiSql->body());
        self::assertCount(2, $multiPayload['sets']);
        self::assertCount(3, $multiPayload['sets'][0]['rows']);
        self::assertCount(3, $multiPayload['sets'][1]['rows']);

        $blockedSql = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/query/run-sql',
            ['_token' => 'tok', 'sql' => 'DROP TABLE customers'],
        ));
        self::assertSame(422, $blockedSql->status());

        $run = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/query/run',
            [
                '_token' => 'tok',
                'tables' => ['orders', 'customers'],
                'fields' => [
                    ['table' => 'orders', 'column' => 'order_no', 'show' => '1', 'sort' => 'asc'],
                    ['table' => 'customers', 'column' => 'email', 'show' => '1'],
                ],
                'match' => 'all',
                'limit' => 50,
            ],
        ));

        self::assertSame(200, $run->status());
        $payload = json_decode($run->body(), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($payload['ok']);
        self::assertStringContainsString('INNER JOIN', $payload['sql']);
        self::assertSame(['orders.order_no', 'customers.email'], $payload['columns']);
        self::assertCount(3, $payload['rows']);

        $aggregate = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/query/run',
            [
                '_token' => 'tok',
                'tables' => ['customers', 'orders'],
                'distinct' => '1',
                'fields' => [
                    ['table' => 'customers', 'column' => 'email', 'show' => '1'],
                    ['table' => 'customers', 'column' => 'id', 'show' => '1', 'aggregate' => 'COUNT', 'criteria' => '> 0'],
                ],
                'joins' => [[
                    'from' => 'orders',
                    'columns' => ['customer_id'],
                    'to' => 'customers',
                    'toColumns' => ['id'],
                    'type' => 'LEFT',
                ]],
                'match' => 'all',
                'limit' => 50,
            ],
        ));

        self::assertSame(200, $aggregate->status());
        $payload = json_decode($aggregate->body(), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($payload['ok']);
        self::assertStringContainsString('SELECT DISTINCT', $payload['sql']);
        self::assertStringContainsString('LEFT JOIN', $payload['sql']);
        self::assertStringContainsString('GROUP BY', $payload['sql']);
        self::assertStringContainsString('HAVING', $payload['sql']);
        self::assertCount(3, $payload['rows']);

        $aliasRun = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/query/run',
            [
                '_token' => 'tok',
                'tables' => ['c' => 'customers', 'o' => 'orders'],
                'fields' => [
                    ['table' => 'c', 'column' => 'email', 'show' => '1'],
                    ['table' => 'o', 'column' => 'order_no', 'show' => '1'],
                ],
                'joins' => [[
                    'from' => 'o',
                    'columns' => ['customer_id'],
                    'to' => 'c',
                    'toColumns' => ['id'],
                    'type' => 'LEFT',
                ]],
                'limit' => 10,
            ],
        ));
        self::assertSame(200, $aliasRun->status());
        $aliasPayload = json_decode($aliasRun->body(), true, 512, JSON_THROW_ON_ERROR);
        self::assertStringContainsString('AS `c`', $aliasPayload['sql']);
        self::assertStringContainsString('LEFT JOIN', $aliasPayload['sql']);
        self::assertStringContainsString('AS `o`', $aliasPayload['sql']);

        $selfJoin = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/query/run',
            [
                '_token' => 'tok',
                'tables' => ['c1' => 'customers', 'c2' => 'customers'],
                'fields' => [
                    ['table' => 'c1', 'column' => 'email', 'show' => '1'],
                    ['table' => 'c2', 'column' => 'email', 'show' => '1'],
                ],
                'joins' => [[
                    'from' => 'c1',
                    'columns' => ['id'],
                    'to' => 'c2',
                    'toColumns' => ['id'],
                    'type' => 'INNER',
                ]],
                'limit' => 10,
            ],
        ));
        self::assertSame(200, $selfJoin->status());
        $selfPayload = json_decode($selfJoin->body(), true, 512, JSON_THROW_ON_ERROR);
        self::assertStringContainsString('AS `c1`', $selfPayload['sql']);
        self::assertStringContainsString('AS `c2`', $selfPayload['sql']);

        $noAuto = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/query/run',
            [
                '_token' => 'tok',
                'tables' => ['orders', 'customers'],
                'fields' => [
                    ['table' => 'orders', 'column' => 'order_no', 'show' => '1'],
                    ['table' => 'customers', 'column' => 'email', 'show' => '1'],
                ],
                'no_auto_joins' => ['customers'],
            ],
        ));
        self::assertSame(200, $noAuto->status());
        $noAutoPayload = json_decode($noAuto->body(), true, 512, JSON_THROW_ON_ERROR);
        self::assertStringContainsString('CROSS JOIN', $noAutoPayload['sql']);
        self::assertStringNotContainsString('INNER JOIN', $noAutoPayload['sql']);

        $bad = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/query/run',
            [
                '_token' => 'tok',
                'tables' => ['orders'],
                'fields' => [['table' => 'orders', 'column' => 'bogus', 'show' => '1']],
            ],
        ));
        self::assertSame(422, $bad->status());
        self::assertFalse(json_decode($bad->body(), true, 512, JSON_THROW_ON_ERROR)['ok']);
    }

    public function testActionSqlCanBeParsedBackIntoTheDesigner(): void
    {
        $update = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/query/parse-action',
            ['_token' => 'tok', 'sql' => "UPDATE customers SET email = 'done' WHERE id = 1"],
        ));
        self::assertSame(200, $update->status(), $update->body());
        $updateSpec = json_decode($update->body(), true, 512, JSON_THROW_ON_ERROR)['spec'];
        self::assertSame('update', $updateSpec['type']);
        self::assertSame('customers', $updateSpec['table']);
        self::assertSame('email', $updateSpec['values'][0]['column']);
        self::assertSame('done', $updateSpec['values'][0]['value']);
        self::assertSame('id', $updateSpec['where'][0]['column']);

        $delete = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/query/parse-action',
            ['_token' => 'tok', 'sql' => 'DELETE FROM customers WHERE id = 2'],
        ));
        self::assertSame(200, $delete->status());
        $deleteSpec = json_decode($delete->body(), true, 512, JSON_THROW_ON_ERROR)['spec'];
        self::assertSame('delete', $deleteSpec['type']);
        self::assertSame('id', $deleteSpec['where'][0]['column']);

        $insert = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/query/parse-action',
            ['_token' => 'tok', 'sql' => "INSERT INTO customers (email) VALUES ('new')"],
        ));
        self::assertSame(200, $insert->status());
        $insertSpec = json_decode($insert->body(), true, 512, JSON_THROW_ON_ERROR)['spec'];
        self::assertSame('insert', $insertSpec['type']);
        self::assertSame('new', $insertSpec['values'][0]['value']);
    }

    public function testConsoleFlowDetectsAndConfirmsWrites(): void
    {
        $this->pdo->exec('CREATE TABLE console_scratch (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(20))');
        $this->pdo->exec("INSERT INTO console_scratch (name) VALUES ('one'), ('two')");

        try {
            $detect = $this->app()->handle(Request::create(
                'POST',
                '/databases/' . $this->database . '/query/run-sql',
                ['_token' => 'tok', 'console' => '1', 'sql' => 'UPDATE console_scratch SET name = \'changed\' WHERE id = 1'],
            ));
            self::assertSame(200, $detect->status());
            $detectPayload = json_decode($detect->body(), true, 512, JSON_THROW_ON_ERROR);
            self::assertTrue($detectPayload['needs_confirm']);
            self::assertSame(['UPDATE'], $detectPayload['types']);

            $run = $this->app()->handle(Request::create(
                'POST',
                '/databases/' . $this->database . '/query/run-sql',
                [
                    '_token' => 'tok',
                    'console' => '1',
                    'confirm' => '1',
                    'sql' => 'UPDATE console_scratch SET name = \'changed\' WHERE id = 1',
                ],
            ));
            self::assertSame(200, $run->status());
            $runPayload = json_decode($run->body(), true, 512, JSON_THROW_ON_ERROR);
            self::assertTrue($runPayload['ok']);
            self::assertSame(1, $runPayload['sets'][0]['affected']);
            self::assertSame('changed', (string) $this->pdo->query('SELECT name FROM console_scratch WHERE id = 1')->fetchColumn());

            $unsafe = $this->app()->handle(Request::create(
                'POST',
                '/databases/' . $this->database . '/query/run-sql',
                ['_token' => 'tok', 'console' => '1', 'confirm' => '1', 'sql' => 'DELETE FROM console_scratch'],
            ));
            $unsafePayload = json_decode($unsafe->body(), true, 512, JSON_THROW_ON_ERROR);
            self::assertTrue($unsafePayload['needs_ack']);
        } finally {
            $this->pdo->exec('DROP TABLE IF EXISTS console_scratch');
        }
    }

    public function testVisualActionQueries(): void
    {
        $this->pdo->exec('CREATE TABLE action_scratch (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(50), qty INT)');

        try {
            $insert = $this->app()->handle(Request::create(
                'POST',
                '/databases/' . $this->database . '/query/action/preview',
                [
                    '_token' => 'tok',
                    'type' => 'insert',
                    'table' => 'action_scratch',
                    'values' => [
                        ['column' => 'name', 'value' => 'first'],
                        ['column' => 'qty', 'value' => '3'],
                    ],
                ],
            ));
            self::assertSame(200, $insert->status());
            $insertPreview = json_decode($insert->body(), true, 512, JSON_THROW_ON_ERROR);
            self::assertStringStartsWith('INSERT INTO', $insertPreview['sql']);

            $run = $this->app()->handle(Request::create(
                'POST',
                '/databases/' . $this->database . '/query/action/run',
                [
                    '_token' => 'tok',
                    'type' => 'insert',
                    'table' => 'action_scratch',
                    'values' => [
                        ['column' => 'name', 'value' => 'first'],
                        ['column' => 'qty', 'value' => '3'],
                    ],
                    'confirm' => '1',
                ],
            ));
            self::assertSame(200, $run->status());
            self::assertSame('first', (string) $this->pdo->query('SELECT name FROM action_scratch WHERE id = 1')->fetchColumn());

            $update = $this->app()->handle(Request::create(
                'POST',
                '/databases/' . $this->database . '/query/action/run',
                [
                    '_token' => 'tok',
                    'type' => 'update',
                    'table' => 'action_scratch',
                    'values' => [['column' => 'name', 'value' => 'changed']],
                    'where' => [['column' => 'id', 'operator' => '=', 'value' => '1']],
                    'confirm' => '1',
                ],
            ));
            self::assertSame(200, $update->status());
            self::assertSame('changed', (string) $this->pdo->query('SELECT name FROM action_scratch WHERE id = 1')->fetchColumn());

            $unsafe = $this->app()->handle(Request::create(
                'POST',
                '/databases/' . $this->database . '/query/action/run',
                [
                    '_token' => 'tok',
                    'type' => 'update',
                    'table' => 'action_scratch',
                    'values' => [['column' => 'name', 'value' => 'all']],
                    'confirm' => '1',
                ],
            ));
            self::assertSame(422, $unsafe->status());

            $delete = $this->app()->handle(Request::create(
                'POST',
                '/databases/' . $this->database . '/query/action/run',
                [
                    '_token' => 'tok',
                    'type' => 'delete',
                    'table' => 'action_scratch',
                    'where' => [['column' => 'id', 'operator' => '=', 'value' => '1']],
                    'confirm' => '1',
                ],
            ));
            self::assertSame(200, $delete->status());
            self::assertSame('0', (string) $this->pdo->query('SELECT COUNT(*) FROM action_scratch')->fetchColumn());
        } finally {
            $this->pdo->exec('DROP TABLE IF EXISTS action_scratch');
        }
    }

    public function testObjectEditorUpdatesAndDropsAView(): void
    {
        $this->pdo->exec('CREATE VIEW scratch_view AS SELECT id, email FROM customers');

        $listing = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database . '/objects',
        ));
        self::assertSame(200, $listing->status());
        self::assertStringContainsString('/objects/view/scratch_view/edit', $listing->body());
        self::assertStringContainsString('drop_object', $listing->body());

        $form = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database . '/objects/view/scratch_view/edit',
        ));
        self::assertSame(200, $form->status());
        self::assertStringContainsString('CREATE', $form->body());

        $definition = 'CREATE VIEW `' . $this->database . '`.`scratch_view` AS SELECT id + 1 AS id FROM `' . $this->database . '`.`customers`';
        $preview = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/preview',
            [
                '_token' => 'tok',
                'op' => 'save_object',
                'type' => 'view',
                'name' => 'scratch_view',
                'existing' => '1',
                'definition' => $definition,
                'back' => '/databases/' . $this->database . '/objects',
            ],
        ));
        self::assertSame(200, $preview->status());
        self::assertStringContainsString('DROP VIEW', html_entity_decode($preview->body()));
        self::assertSame(1, preg_match('/name="token" value="([^"]+)"/', $preview->body(), $matches));
        $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/apply',
            ['_token' => 'tok', 'token' => $matches[1]],
        ));
        self::assertStringContainsString('+ 1', (string) $this->pdo->query(
            "SELECT view_definition FROM information_schema.views
             WHERE table_schema = '" . $this->database . "' AND table_name = 'scratch_view'",
        )->fetchColumn());

        $drop = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/preview',
            [
                '_token' => 'tok',
                'op' => 'drop_object',
                'type' => 'view',
                'name' => 'scratch_view',
                'back' => '/databases/' . $this->database . '/objects',
            ],
        ));
        self::assertSame(200, $drop->status());
        self::assertSame(1, preg_match('/name="token" value="([^"]+)"/', $drop->body(), $dropMatches));
        $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/ddl/apply',
            ['_token' => 'tok', 'token' => $dropMatches[1]],
        ));
        self::assertSame('0', (string) $this->pdo->query(
            "SELECT COUNT(*) FROM information_schema.views
             WHERE table_schema = '" . $this->database . "' AND table_name = 'scratch_view'",
        )->fetchColumn());
    }

    public function testDestructiveSqlNeedsConfirmationAndErrorsAreFriendly(): void
    {
        $this->pdo->exec('CREATE TABLE scratch_rows (id INT PRIMARY KEY)');
        $this->pdo->exec('INSERT INTO scratch_rows VALUES (1)');

        $blocked = $this->app()->handle(Request::create(
            'POST',
            '/sql',
            ['_token' => 'tok', 'sql' => 'DROP TABLE scratch_rows', 'database' => $this->database],
        ));
        self::assertSame(200, $blocked->status());
        self::assertStringContainsString('Destructive statement', $blocked->body());
        self::assertStringContainsString('This statement drops a table.', $blocked->body());
        self::assertStringContainsString('name="ack"', $blocked->body());
        self::assertSame('1', (string) $this->pdo->query(
            "SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = '" . $this->database . "' AND table_name = 'scratch_rows'",
        )->fetchColumn());

        $confirmed = $this->app()->handle(Request::create(
            'POST',
            '/sql',
            ['_token' => 'tok', 'sql' => 'DROP TABLE scratch_rows', 'database' => $this->database, 'confirm' => '1', 'ack' => '1'],
        ));
        self::assertSame(200, $confirmed->status());
        self::assertSame('0', (string) $this->pdo->query(
            "SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = '" . $this->database . "' AND table_name = 'scratch_rows'",
        )->fetchColumn());

        $error = $this->app()->handle(Request::create(
            'POST',
            '/sql',
            ['_token' => 'tok', 'sql' => 'SELECT * FROM definitely_missing', 'database' => $this->database],
        ));
        self::assertSame(200, $error->status());
        self::assertStringContainsString('Unknown table.', $error->body());
        self::assertStringContainsString('Technical details', $error->body());
    }

    public function testDatabaseAndTableSqlBackups(): void
    {
        $database = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database . '/export.sql',
        ));
        self::assertSame(200, $database->status());
        self::assertStringContainsString('application/sql', $database->headers()['Content-Type'] ?? '');
        $databaseSql = $this->streamedBody($database);
        self::assertStringContainsString('CREATE TABLE `' . $this->database . '`.`customers`', $databaseSql);
        self::assertStringContainsString('INSERT INTO `' . $this->database . '`.`customers`', $databaseSql);
        self::assertStringContainsString('a@example.com', $databaseSql);

        $table = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database . '/customers/export.sql?structure=0',
        ));
        self::assertSame(200, $table->status());
        $tableSql = $this->streamedBody($table);
        self::assertStringNotContainsString('CREATE TABLE', $tableSql);
        self::assertStringContainsString('INSERT INTO `' . $this->database . '`.`customers`', $tableSql);
    }

    public function testSqlImportPreviewAndApply(): void
    {
        $sql = "CREATE TABLE sql_import_test (id INT PRIMARY KEY, label VARCHAR(20));
"
            . "INSERT INTO sql_import_test VALUES (1, 'one');
"
            . "INSERT INTO sql_import_test VALUES (2, 'two');
";
        $file = tempnam(sys_get_temp_dir(), 'cobalt-sql-');
        file_put_contents($file, $sql);

        try {
            $request = new Request(
                'POST',
                '/databases/' . $this->database . '/import-sql/preview',
                '',
                [],
                ['_token' => 'tok'],
                [],
                false,
                ['file' => [
                    'name' => 'restore.sql',
                    'tmp_name' => $file,
                    'size' => strlen($sql),
                    'error' => UPLOAD_ERR_OK,
                ]],
            );
            $preview = $this->app()->handle($request);
            self::assertSame(200, $preview->status());
            self::assertStringContainsString('Review SQL import', $preview->body());
            self::assertStringContainsString('3', $preview->body());
            self::assertSame(1, preg_match('/name="token" value="([^"]+)"/', $preview->body(), $matches));

            $apply = $this->app()->handle(Request::create(
                'POST',
                '/databases/' . $this->database . '/import-sql/apply',
                ['_token' => 'tok', 'token' => $matches[1], 'confirm' => '1'],
            ));
            self::assertSame(302, $apply->status());
            self::assertSame('2', (string) $this->pdo->query('SELECT COUNT(*) FROM sql_import_test')->fetchColumn());
            self::assertSame('two', (string) $this->pdo->query('SELECT label FROM sql_import_test WHERE id = 2')->fetchColumn());
        } finally {
            @unlink($file);
            $this->pdo->exec('DROP TABLE IF EXISTS sql_import_test');
        }
    }

    public function testSqlBackupRoundTripsThroughImport(): void
    {
        $this->pdo->exec('CREATE TABLE backup_roundtrip (id INT PRIMARY KEY, label VARCHAR(20))');
        $this->pdo->exec("INSERT INTO backup_roundtrip VALUES (7, 'restored')");

        $backup = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database . '/backup_roundtrip/export.sql',
        ));
        self::assertSame(200, $backup->status());
        $sql = $this->streamedBody($backup);
        self::assertStringContainsString('DROP TABLE IF EXISTS', $sql);

        $this->pdo->exec('DROP TABLE backup_roundtrip');
        $file = tempnam(sys_get_temp_dir(), 'cobalt-restore-');
        file_put_contents($file, $sql);

        try {
            $preview = $this->app()->handle(new Request(
                'POST',
                '/databases/' . $this->database . '/import-sql/preview',
                '',
                [],
                ['_token' => 'tok'],
                [],
                false,
                ['file' => [
                    'name' => 'backup.sql',
                    'tmp_name' => $file,
                    'size' => strlen($sql),
                    'error' => UPLOAD_ERR_OK,
                ]],
            ));
            self::assertSame(200, $preview->status());
            self::assertSame(1, preg_match('/name="token" value="([^"]+)"/', $preview->body(), $matches));

            $apply = $this->app()->handle(Request::create(
                'POST',
                '/databases/' . $this->database . '/import-sql/apply',
                ['_token' => 'tok', 'token' => $matches[1], 'confirm' => '1'],
            ));
            self::assertSame(302, $apply->status());
            self::assertSame('restored', (string) $this->pdo->query('SELECT label FROM backup_roundtrip WHERE id = 7')->fetchColumn());
        } finally {
            @unlink($file);
            $this->pdo->exec('DROP TABLE IF EXISTS backup_roundtrip');
        }
    }

    public function testDatabaseTreeActionsAndCopyDatabase(): void
    {
        $tree = $this->app()->handle(Request::create('GET', '/databases'));
        self::assertSame(200, $tree->status());
        self::assertStringContainsString('db-actions', $tree->body());
        self::assertStringContainsString('/copy', $tree->body());
        self::assertStringContainsString('/export.sql', $tree->body());
        self::assertStringContainsString('/drop', $tree->body());
        $databasePage = $this->app()->handle(Request::create('GET', '/databases/' . $this->database));
        self::assertStringContainsString('/import-sqlite', $databasePage->body());
        self::assertStringContainsString('/export.sqlite', $databasePage->body());

        $target = 'cobalt_db_copy_' . bin2hex(random_bytes(4));
        $copy = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/copy',
            ['_token' => 'tok', 'name' => $target, 'include_data' => '1'],
        ));
        self::assertSame(302, $copy->status());

        try {
            $targetPdo = new PDO(
                sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $this->host(), $this->port(), $target),
                $this->user(),
                $this->password(),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
            self::assertSame('3', (string) $targetPdo->query('SELECT COUNT(*) FROM customers')->fetchColumn());
            self::assertSame('3', (string) $targetPdo->query('SELECT COUNT(*) FROM orders')->fetchColumn());
            self::assertSame('1', (string) $targetPdo->query(
                "SELECT COUNT(*) FROM information_schema.table_constraints
                 WHERE constraint_schema = '" . $target . "' AND table_name = 'orders' AND constraint_type = 'FOREIGN KEY'",
            )->fetchColumn());
        } finally {
            $this->pdo->exec('DROP DATABASE IF EXISTS `' . $target . '`');
        }
    }

    public function testSqliteImportPreviewAndApply(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'cobalt-sqlite-');
        $sqlite = new PDO('sqlite:' . $file);
        $sqlite->exec('CREATE TABLE import_test_sqlite (id INTEGER PRIMARY KEY, label TEXT, amount REAL)');
        $sqlite->exec('CREATE UNIQUE INDEX idx_import_label ON import_test_sqlite (label)');
        $sqlite->exec("INSERT INTO import_test_sqlite VALUES (1, 'one', 1.5), (2, 'two', 2.5)");
        $sqlite = null;
        $sql = file_get_contents($file);
        self::assertNotFalse($sql);

        try {
            $preview = $this->app()->handle(new Request(
                'POST',
                '/databases/' . $this->database . '/import-sqlite/preview',
                '',
                [],
                ['_token' => 'tok'],
                [],
                false,
                ['file' => [
                    'name' => 'import.sqlite',
                    'tmp_name' => $file,
                    'size' => strlen($sql),
                    'error' => UPLOAD_ERR_OK,
                ]],
            ));
            self::assertSame(200, $preview->status());
            self::assertStringContainsString('import_test_sqlite', $preview->body());
            self::assertSame(1, preg_match('/name="token" value="([^"]+)"/', $preview->body(), $matches));

            $apply = $this->app()->handle(Request::create(
                'POST',
                '/databases/' . $this->database . '/import-sqlite/apply',
                ['_token' => 'tok', 'token' => $matches[1], 'confirm' => '1'],
            ));
            self::assertSame(302, $apply->status());
            self::assertSame('2', (string) $this->pdo->query('SELECT COUNT(*) FROM import_test_sqlite')->fetchColumn());
            self::assertSame('two', (string) $this->pdo->query('SELECT label FROM import_test_sqlite WHERE id = 2')->fetchColumn());
            self::assertSame('1', (string) $this->pdo->query(
                "SELECT COUNT(DISTINCT index_name) FROM information_schema.statistics
                 WHERE table_schema = '" . $this->database . "' AND table_name = 'import_test_sqlite' AND index_name = 'idx_import_label'",
            )->fetchColumn());
        } finally {
            @unlink($file);
            $this->pdo->exec('DROP TABLE IF EXISTS import_test_sqlite');
        }
    }

    public function testCsvArchiveAndSqliteExports(): void
    {
        $csv = $this->app()->handle(Request::create('GET', '/databases/' . $this->database . '/export.csv'));
        self::assertSame(200, $csv->status());
        self::assertStringContainsString('application/zip', $csv->headers()['Content-Type'] ?? '');
        $zipPath = tempnam(sys_get_temp_dir(), 'cobalt-export-');
        file_put_contents($zipPath, $this->streamedBody($csv));
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($zipPath) === true);
        self::assertNotFalse($zip->locateName('customers.csv'));
        $zip->close();
        @unlink($zipPath);

        $sqliteExport = $this->app()->handle(Request::create('GET', '/databases/' . $this->database . '/export.sqlite'));
        self::assertSame(200, $sqliteExport->status());
        self::assertStringContainsString('application/vnd.sqlite3', $sqliteExport->headers()['Content-Type'] ?? '');
        $sqlitePath = tempnam(sys_get_temp_dir(), 'cobalt-export-');
        file_put_contents($sqlitePath, $this->streamedBody($sqliteExport));
        $sqlite = new PDO('sqlite:' . $sqlitePath);
        self::assertSame('3', (string) $sqlite->query('SELECT COUNT(*) FROM customers')->fetchColumn());
        self::assertSame('3', (string) $sqlite->query('SELECT COUNT(*) FROM orders')->fetchColumn());
        @unlink($sqlitePath);
    }

    public function testSqlConsoleRemembersLastQueryAndExposesInlineEditing(): void
    {
        $sql = 'SELECT * FROM customers ORDER BY id';
        $run = $this->app()->handle(Request::create(
            'POST',
            '/sql',
            ['_token' => 'tok', 'database' => $this->database, 'sql' => $sql],
        ));
        self::assertSame(200, $run->status());
        self::assertStringContainsString('id="sql-results"', $run->body());
        self::assertStringContainsString('is-editable', $run->body());
        self::assertStringContainsString('Fetch last query', $run->body());
        self::assertSame(1, preg_match('/data-key="([^"]+)"/', $run->body(), $keyMatch));

        $cell = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/customers/cell',
            [
                '_token' => 'tok',
                'column' => 'name',
                'key' => $keyMatch[1],
                'value' => 'Alice Updated',
            ],
        ));
        $cellData = json_decode($cell->body(), true);
        self::assertTrue($cellData['ok'] ?? false);
        self::assertSame('Alice Updated', (string) $this->pdo->query('SELECT name FROM customers WHERE id = 1')->fetchColumn());

        $page = $this->app()->handle(Request::create('GET', '/sql'));
        self::assertStringContainsString('SELECT * FROM customers ORDER BY id', $page->body());
        self::assertStringContainsString('sql-editor.js', $page->body());
    }

    public function testSqlSchemaEndpointFeedsAutocomplete(): void
    {
        $response = $this->app()->handle(Request::create(
            'GET',
            '/sql/schema?database=' . $this->database,
        ));
        self::assertSame(200, $response->status());
        $payload = json_decode($response->body(), true);
        self::assertIsArray($payload);
        $names = array_column($payload['tables'] ?? [], 'name');
        self::assertContains('customers', $names);
        $customers = array_values(array_filter($payload['tables'], static fn (array $table): bool => $table['name'] === 'customers'))[0];
        self::assertContains('email', array_column($customers['columns'], 'name'));
    }

    public function testBulkTableDropAndCopy(): void
    {
        $this->pdo->exec('CREATE TABLE bulk_source (id INT PRIMARY KEY, label VARCHAR(20))');
        $this->pdo->exec("INSERT INTO bulk_source VALUES (1, 'one'), (2, 'two')");
        $this->pdo->exec('CREATE TABLE bulk_copy (id INT PRIMARY KEY, label VARCHAR(20))');
        $this->pdo->exec("INSERT INTO bulk_copy VALUES (1, 'one')");
        $this->pdo->exec('CREATE TRIGGER bulk_copy_bi BEFORE INSERT ON bulk_copy FOR EACH ROW SET NEW.label = UPPER(NEW.label)');
        $this->pdo->exec('CREATE TABLE bulk_move (id INT PRIMARY KEY)');

        $listing = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database,
        ));
        self::assertSame(200, $listing->status());
        self::assertStringContainsString('id="table-bulk"', $listing->body());
        self::assertStringContainsString('name="tables[]"', $listing->body());
        self::assertStringContainsString('id="table-filter"', $listing->body());
        self::assertStringContainsString('id="table-bulk-bar" hidden', $listing->body());
        self::assertStringContainsString('database-actions', $listing->body());

        $confirm = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/tables/bulk',
            [
                '_token' => 'tok',
                'action' => 'drop',
                'tables' => ['bulk_source'],
            ],
        ));
        self::assertSame(200, $confirm->status());
        self::assertStringContainsString('This permanently deletes', $confirm->body());
        self::assertStringContainsString('I understand this action cannot be undone.', $confirm->body());
        self::assertSame('1', (string) $this->pdo->query(
            "SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = '" . $this->database . "' AND table_name = 'bulk_source'",
        )->fetchColumn());

        $apply = $this->app()->handle(Request::create(
            'POST',
            '/databases/' . $this->database . '/tables/bulk/apply',
            [
                '_token' => 'tok',
                'action' => 'drop',
                'tables' => ['bulk_source'],
                'confirm' => '1',
            ],
        ));
        self::assertSame(302, $apply->status());
        self::assertSame('0', (string) $this->pdo->query(
            "SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = '" . $this->database . "' AND table_name = 'bulk_source'",
        )->fetchColumn());

        $target = 'cobalt_bulk_' . bin2hex(random_bytes(4));
        $this->pdo->exec('CREATE DATABASE `' . $target . '`');

        try {
            $copyConfirm = $this->app()->handle(Request::create(
                'POST',
                '/databases/' . $this->database . '/tables/bulk',
                [
                    '_token' => 'tok',
                    'action' => 'copy',
                    'target' => $target,
                    'include_data' => '1',
                    'tables' => ['bulk_copy'],
                ],
            ));
            self::assertSame(200, $copyConfirm->status());
            self::assertStringContainsString('This copies the selected tables', $copyConfirm->body());
            self::assertStringContainsString($target, $copyConfirm->body());

            $copyApply = $this->app()->handle(Request::create(
                'POST',
                '/databases/' . $this->database . '/tables/bulk/apply',
                [
                    '_token' => 'tok',
                    'action' => 'copy',
                    'target' => $target,
                    'include_data' => '1',
                    'tables' => ['bulk_copy'],
                    'confirm' => '1',
                ],
            ));
            self::assertSame(302, $copyApply->status());
            self::assertSame('1', (string) $this->pdo->query('SELECT COUNT(*) FROM `' . $target . '`.bulk_copy')->fetchColumn());
            self::assertSame('one', (string) $this->pdo->query('SELECT label FROM `' . $target . '`.bulk_copy WHERE id = 1')->fetchColumn());
            $this->pdo->exec("INSERT INTO `" . $target . "`.bulk_copy VALUES (2, 'two')");
            self::assertSame('TWO', (string) $this->pdo->query('SELECT label FROM `' . $target . '`.bulk_copy WHERE id = 2')->fetchColumn());

            $moveConfirm = $this->app()->handle(Request::create(
                'POST',
                '/databases/' . $this->database . '/tables/bulk',
                [
                    '_token' => 'tok',
                    'action' => 'move',
                    'target' => $target,
                    'tables' => ['bulk_move'],
                ],
            ));
            self::assertSame(200, $moveConfirm->status());
            self::assertStringContainsString('This moves the selected tables', $moveConfirm->body());

            $moveApply = $this->app()->handle(Request::create(
                'POST',
                '/databases/' . $this->database . '/tables/bulk/apply',
                [
                    '_token' => 'tok',
                    'action' => 'move',
                    'target' => $target,
                    'tables' => ['bulk_move'],
                    'confirm' => '1',
                ],
            ));
            self::assertSame(302, $moveApply->status());
            self::assertSame('0', (string) $this->pdo->query(
                "SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = '" . $this->database . "' AND table_name = 'bulk_move'",
            )->fetchColumn());
            self::assertSame('1', (string) $this->pdo->query(
                "SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = '" . $target . "' AND table_name = 'bulk_move'",
            )->fetchColumn());
        } finally {
            $this->pdo->exec('DROP DATABASE IF EXISTS `' . $target . '`');
        }
    }

    public function testWelcomeDashboardRendersPersonalOverview(): void
    {
        $response = $this->app()->handle(Request::create('GET', '/'));

        self::assertSame(200, $response->status());
        $body = $response->body();
        self::assertStringContainsString('home-hero', $body);
        self::assertStringContainsString('Welcome back', $body);
        self::assertStringContainsString('Recent databases', $body);
        self::assertStringContainsString('Largest databases', $body);
        self::assertStringContainsString('home-size-bar', $body);
        self::assertStringContainsString('home-tools', $body);
    }

    public function testPaletteCookieSetsDocumentThemeAndPicker(): void
    {
        $_COOKIE['cobalt_palette'] = 'red';

        try {
            $response = $this->app()->handle(Request::create('GET', '/databases/' . $this->database . '/orders'));
        } finally {
            unset($_COOKIE['cobalt_palette']);
        }

        self::assertSame(200, $response->status());
        self::assertStringContainsString('data-palette="red"', $response->body());
        self::assertStringContainsString('Color theme', $response->body());
        self::assertStringContainsString('palette-swatch--red', $response->body());
    }

    public function testGridHasColumnControlsAndShellHasMobileNavigation(): void
    {
        $response = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database . '/orders',
        ));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('grid-columns', $response->body());
        self::assertStringContainsString('data-col-toggle="order_no"', $response->body());
        self::assertStringContainsString('data-resize="order_no"', $response->body());
        self::assertStringContainsString('mobile-nav-toggle', $response->body());
        self::assertStringContainsString('mobile-nav.js', $response->body());
    }

    public function testServerAndObjectsPagesRender(): void
    {
        $server = $this->app()->handle(Request::create('GET', '/server'));
        self::assertSame(200, $server->status());
        self::assertStringContainsString('Process list', $server->body());
        self::assertStringContainsString('Status variables', $server->body());
        self::assertStringContainsString('Server variables', $server->body());

        $objects = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database . '/objects',
        ));
        self::assertSame(200, $objects->status());
        self::assertStringContainsString('Objects', $objects->body());
        self::assertStringContainsString('Views', $objects->body());
        self::assertStringContainsString('Routines', $objects->body());
        self::assertStringContainsString('Triggers', $objects->body());
        self::assertStringContainsString('Events', $objects->body());
    }

    public function testDatabaseTreePageRendersSearchableTree(): void
    {
        $response = $this->app()->handle(Request::create('GET', '/databases'));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('db-tree-wrap', $response->body());
        self::assertStringContainsString('id="db-filter"', $response->body());
        self::assertStringContainsString('database-tree.js', $response->body());
        self::assertStringContainsString($this->database, $response->body());
    }

    public function testTableListSortingLinks(): void
    {
        $response = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database . '?sort=rows&dir=desc',
        ));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('sort=name', $response->body());
        self::assertStringContainsString('sort=size', $response->body());
        self::assertStringContainsString('class="sort-link"', $response->body());
    }

    public function testLocaleSwitchesUiAndJavaScriptStrings(): void
    {
        $_COOKIE['cobalt_locale'] = 'fr';

        try {
            $response = $this->app()->handle(Request::create(
                'GET',
                '/databases/' . $this->database . '/orders',
            ));
        } finally {
            unset($_COOKIE['cobalt_locale']);
        }

        self::assertSame(200, $response->status());
        $body = $response->body();
        self::assertStringContainsString('lang="fr"', $body);
        self::assertStringContainsString('Bases de données', $body);
        self::assertStringContainsString('Se déconnecter', $body);
        self::assertStringContainsString('cobalt-i18n', $body);
        self::assertSame(1, preg_match('/<script type="application\/json" id="cobalt-i18n">(.*?)<\/script>/s', $body, $matches));
        $strings = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('Enregistrer', $strings['Save']);
        self::assertSame('Structure', $strings['Structure']);
    }

    public function testUnknownTableIs404(): void
    {
        $response = $this->app()->handle(Request::create(
            'GET',
            '/databases/' . $this->database . '/no_such_table',
        ));

        self::assertSame(404, $response->status());
    }

    private function browser(string $table): TableBrowser
    {
        $server = ServerConnection::open($this->credentials());
        $model = $server->schema($this->database)->table($table);
        self::assertNotNull($model);

        return new TableBrowser($server->pdo(), $model);
    }

    private function streamedBody(\Cobalt\Http\Response $response): string
    {
        ob_start();
        $response->send();

        return (string) ob_get_clean();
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
