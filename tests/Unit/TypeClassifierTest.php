<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\TypeClassifier;
use PHPUnit\Framework\TestCase;

final class TypeClassifierTest extends TestCase
{
    public function testIntegersAndDecimalsAreNumbers(): void
    {
        $classifier = new TypeClassifier();

        self::assertSame(TypeClassifier::NUMBER, $classifier->family('int unsigned', 'int'));
        self::assertSame(TypeClassifier::NUMBER, $classifier->family('bigint', 'bigint'));
        self::assertSame(TypeClassifier::NUMBER, $classifier->family('decimal(10,2)', 'decimal'));
    }

    public function testTinyintOneIsBoolean(): void
    {
        $classifier = new TypeClassifier();

        self::assertSame(TypeClassifier::BOOLEAN, $classifier->family('tinyint(1)', 'tinyint'));
        self::assertSame(TypeClassifier::NUMBER, $classifier->family('tinyint(4)', 'tinyint'));
    }

    public function testStringsAndBlobs(): void
    {
        $classifier = new TypeClassifier();

        self::assertSame(TypeClassifier::TEXT, $classifier->family('varchar(190)', 'varchar'));
        self::assertSame(TypeClassifier::TEXT, $classifier->family('longtext', 'longtext'));
        self::assertSame(TypeClassifier::BINARY, $classifier->family('varbinary(64)', 'varbinary'));
        self::assertSame(TypeClassifier::BINARY, $classifier->family('longblob', 'longblob'));
    }

    public function testEnumsJsonAndSpatial(): void
    {
        $classifier = new TypeClassifier();

        self::assertSame(TypeClassifier::ENUM, $classifier->family("enum('a','b')", 'enum'));
        self::assertSame(TypeClassifier::SET, $classifier->family("set('a','b')", 'set'));
        self::assertSame(TypeClassifier::JSON, $classifier->family('json', 'json'));
        self::assertSame(TypeClassifier::SPATIAL, $classifier->family('point', 'point'));
    }

    public function testDatesAndUnknownTypes(): void
    {
        $classifier = new TypeClassifier();

        self::assertSame(TypeClassifier::DATE, $classifier->family('timestamp', 'timestamp'));
        self::assertSame(TypeClassifier::DATE, $classifier->family('year', 'year'));
        self::assertSame(TypeClassifier::OTHER, $classifier->family('vector(3)', 'vector'));
    }
}
