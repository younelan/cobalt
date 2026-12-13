<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\Sql\SqlSafety;
use PHPUnit\Framework\TestCase;

final class SqlSafetyTest extends TestCase
{
    public function testDropsAndTruncatesAreDestructive(): void
    {
        self::assertTrue(SqlSafety::isDestructive('DROP TABLE users'));
        self::assertTrue(SqlSafety::isDestructive('  truncate table users'));
        self::assertTrue(SqlSafety::isDestructive('ALTER TABLE users DROP COLUMN email'));
    }

    public function testUnqualifiedDeleteAndUpdateAreDestructiveButWhereIsNot(): void
    {
        self::assertTrue(SqlSafety::isDestructive('DELETE FROM users'));
        self::assertTrue(SqlSafety::isDestructive('UPDATE users SET active = 0'));
        self::assertFalse(SqlSafety::isDestructive('DELETE FROM users WHERE id = 1'));
        self::assertFalse(SqlSafety::isDestructive('UPDATE users SET active = 0 WHERE id = 1'));
    }

    public function testStringsSubqueriesAndCommentsDoNotFoolTheCheck(): void
    {
        self::assertFalse(SqlSafety::isDestructive("SELECT 'DELETE FROM users'"));
        self::assertFalse(SqlSafety::isDestructive("SELECT * FROM logs WHERE message = 'DROP TABLE users'"));
        self::assertFalse(SqlSafety::isDestructive("-- DELETE FROM users\nSELECT 1"));
        self::assertTrue(SqlSafety::isDestructive('DELETE FROM users /* WHERE id = 1 */'));
    }

    public function testClassifiesDropDatabaseAndMultiStatementScripts(): void
    {
        $findings = SqlSafety::findings('SELECT 1; DROP DATABASE `legacy_db`;');
        self::assertCount(1, $findings);
        self::assertSame('drop_database', $findings[0]['kind']);
        self::assertSame('legacy_db', $findings[0]['object']);
        self::assertTrue(SqlSafety::isDestructive('SELECT 1; DROP TABLE users;'));
    }

    public function testWithDeleteIsDetected(): void
    {
        self::assertTrue(SqlSafety::isDestructive('WITH ids AS (SELECT id FROM users) DELETE FROM users'));
        self::assertFalse(SqlSafety::isDestructive('WITH ids AS (SELECT id FROM users) DELETE FROM users WHERE id IN (SELECT id FROM ids)'));
    }

    public function testOrdinaryWritesAreNotDestructive(): void
    {
        self::assertFalse(SqlSafety::isDestructive('INSERT INTO users (name) VALUES (\'a\')'));
        self::assertTrue(SqlSafety::isDestructive('REPLACE INTO users (id) VALUES (1)'));
    }
}
