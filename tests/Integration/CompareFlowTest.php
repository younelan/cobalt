<?php

declare(strict_types=1);

namespace Cobalt\Tests\Integration;

use Cobalt\App;
use Cobalt\Db\ConnectionFailed;
use Cobalt\Db\Credentials;
use Cobalt\Db\ServerConnection;
use Cobalt\Http\Request;
use PHPUnit\Framework\TestCase;

/**
 * Boots the real app against a real server and requests the compare screens. Skips when no
 * MySQL answers.
 */
final class CompareFlowTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        $_COOKIE = [];

        $credentials = $this->credentials();

        try {
            ServerConnection::open($credentials);
        } catch (ConnectionFailed $failed) {
            self::markTestSkipped('No MySQL for integration tests: ' . $failed->getMessage());
        }

        $_SESSION['cobalt_credentials'] = $credentials->toSession();
    }

    public function testCompareOpensOnAComparison(): void
    {
        $response = $this->app()->handle(Request::create('GET', '/compare'));

        self::assertSame(302, $response->status());
        self::assertStringStartsWith('/index.php/compare/', $response->headers()['Location']);
    }

    public function testHomeShowsServerSummary(): void
    {
        $response = $this->app()->handle(Request::create('GET', '/'));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Welcome', $response->body());
        self::assertStringContainsString('Browse databases', $response->body());
        self::assertStringContainsString('Largest databases', $response->body());
    }

    public function testIdenticalSchemaReportsNoDifferences(): void
    {
        $response = $this->app()->handle(Request::create('GET', '/compare/mysql/mysql'));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Comparison summary', $response->body());
        self::assertStringContainsString('No differences.', $response->body());
    }

    public function testSummaryListsTablesWithStatus(): void
    {
        $response = $this->app()->handle(Request::create('GET', '/compare/mysql/information_schema'));

        self::assertSame(200, $response->status());
        $body = $response->body();
        self::assertStringContainsString('columns_priv', $body);
        self::assertStringContainsString('Comparison summary', $body);
        self::assertStringContainsString('Missing in target', $body);
        self::assertStringContainsString('Tables comparison', $body);
        self::assertStringContainsString('Fix selected', $body);
    }

    public function testResultsFragmentRendersWithoutLayout(): void
    {
        $response = $this->app()->handle(Request::create(
            'GET',
            '/compare/mysql/information_schema/results',
        ));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Comparison summary', $response->body());
        self::assertStringContainsString('class="table-entry"', $response->body());
        self::assertStringNotContainsString('<html', $response->body());
    }

    public function testRowFragmentCanShowDetails(): void
    {
        $response = $this->app()->handle(Request::create(
            'GET',
            '/compare/mysql/mysql/columns_priv/row?with=columns_priv&view=details',
        ));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Column comparison', $response->body());
        self::assertStringContainsString('Index comparison', $response->body());
        self::assertStringContainsString('data-table="columns_priv"', $response->body());
    }

    public function testDetailShowsColumnsForATable(): void
    {
        $response = $this->app()->handle(Request::create('GET', '/compare/mysql/mysql/columns_priv'));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Summary of differences', $response->body());
        self::assertStringContainsString('Columns', $response->body());
        self::assertStringContainsString('Column_name', $response->body());
    }

    public function testDetailCanCompareAgainstADifferentTableName(): void
    {
        $response = $this->app()->handle(
            Request::create('GET', '/compare/mysql/mysql/columns_priv?with=user'),
        );

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Compare with table', $response->body());
        self::assertStringContainsString('<option value="user" selected', $response->body());
    }

    public function testBatchSqlForSelectedTables(): void
    {
        $_SESSION['_csrf'] = 'tok';

        $response = $this->app()->handle(Request::create('POST', '/compare/sql', [
            '_token' => 'tok',
            'left' => 'mysql',
            'right' => 'information_schema',
            'tables' => ['columns_priv'],
        ]));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('name="token"', $response->body());
        self::assertStringContainsString('Apply to', $response->body());
    }

    private function app(): App
    {
        /** @var array<string, mixed> $config */
        $config = require dirname(__DIR__, 2) . '/config/config.php';
        $config['debug'] = true;

        /** @var callable(Request, array<string, mixed>): App $factory */
        $factory = require dirname(__DIR__, 2) . '/src/bootstrap.php';

        return $factory(Request::create('GET', '/compare'), $config);
    }

    private function credentials(): Credentials
    {
        return new Credentials(
            (string) (getenv('COBALT_TEST_HOST') ?: '127.0.0.1'),
            (int) (getenv('COBALT_TEST_PORT') ?: 3306),
            (string) (getenv('COBALT_TEST_USER') ?: 'root'),
            (string) (getenv('COBALT_TEST_PASSWORD') ?: ''),
        );
    }
}
