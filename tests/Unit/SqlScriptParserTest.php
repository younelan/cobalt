<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\Import\SqlScriptParser;
use PHPUnit\Framework\TestCase;

final class SqlScriptParserTest extends TestCase
{
    public function testSplitsSimpleStatementsAndIgnoresCommentsAndStrings(): void
    {
        $statements = (new SqlScriptParser())->parse(
            "-- header\n"
            . "CREATE TABLE t (id INT, note VARCHAR(20));\n"
            . "INSERT INTO t VALUES (1, 'semi; colon');\n"
            . "/* ignored; comment */ INSERT INTO t VALUES (2, 'two');\n"
            . "SELECT 'DROP TABLE t;';",
        );

        self::assertCount(4, $statements);
        self::assertStringContainsString("'semi; colon'", $statements[1]);
        self::assertStringStartsWith('INSERT INTO t VALUES (2', $statements[2]);
        self::assertSame("SELECT 'DROP TABLE t;'", $statements[3]);
    }

    public function testDelimiterDirectiveKeepsRoutineBodiesTogether(): void
    {
        $statements = (new SqlScriptParser())->parse(
            "DELIMITER $$\n"
            . "CREATE PROCEDURE p()\n"
            . "BEGIN\n"
            . "  SELECT 1;\n"
            . "  SELECT 2;\n"
            . "END$$\n"
            . "DELIMITER ;\n"
            . "SELECT 3;",
        );

        self::assertCount(2, $statements);
        self::assertStringContainsString('SELECT 1;', $statements[0]);
        self::assertStringContainsString('SELECT 2;', $statements[0]);
        self::assertSame('SELECT 3', $statements[1]);
    }

    public function testPostgresDollarQuotedBodiesAreNotSplit(): void
    {
        $statements = (new SqlScriptParser())->parse(
            "CREATE FUNCTION f() RETURNS void AS \$body\$\n"
            . "BEGIN\n"
            . "  RAISE NOTICE 'hello; world';\n"
            . "END;\n"
            . "\$body\$ LANGUAGE plpgsql;\n"
            . "SELECT 1;",
        );

        self::assertCount(2, $statements);
        self::assertStringContainsString("\$body\$", $statements[0]);
        self::assertSame('SELECT 1', $statements[1]);
    }

    public function testEmptyScriptHasNoStatements(): void
    {
        self::assertSame([], (new SqlScriptParser())->parse("-- only comments\n\n"));
    }
}
