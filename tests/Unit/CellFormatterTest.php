<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\Browse\CellFormatter;
use Cobalt\Db\Schema\Column;
use Cobalt\Db\TypeClassifier;
use PHPUnit\Framework\TestCase;

final class CellFormatterTest extends TestCase
{
    public function testNullIsLabelled(): void
    {
        $cell = (new CellFormatter())->format($this->column(TypeClassifier::TEXT), null);

        self::assertSame('NULL', $cell['text']);
        self::assertSame('cell--null', $cell['class']);
    }

    public function testEmptyStringIsDistinctFromNull(): void
    {
        $cell = (new CellFormatter())->format($this->column(TypeClassifier::TEXT), '');

        self::assertSame("''", $cell['text']);
        self::assertSame('cell--empty', $cell['class']);
    }

    public function testNumbersAreRightAligned(): void
    {
        $cell = (new CellFormatter())->format($this->column(TypeClassifier::NUMBER), '42');

        self::assertSame('42', $cell['text']);
        self::assertSame('cell--num', $cell['class']);
    }

    public function testBooleansReadAsTrueAndFalse(): void
    {
        $formatter = new CellFormatter();

        self::assertSame('true', $formatter->format($this->column(TypeClassifier::BOOLEAN), '1')['text']);
        self::assertSame('false', $formatter->format($this->column(TypeClassifier::BOOLEAN), '0')['text']);
    }

    public function testBinaryValuesAreSummarised(): void
    {
        $cell = (new CellFormatter())->format($this->column(TypeClassifier::BINARY), "\xDE\xAD\xBE\xEF");

        self::assertSame('[binary 4 B]', $cell['text']);
        self::assertSame('cell--binary', $cell['class']);
    }

    public function testInvalidUtf8IsTreatedAsBinary(): void
    {
        $cell = (new CellFormatter())->format($this->column(TypeClassifier::TEXT), "\xFF\xFE");

        self::assertSame('cell--binary', $cell['class']);
    }

    public function testLongTextIsTruncated(): void
    {
        $cell = (new CellFormatter())->format($this->column(TypeClassifier::TEXT), str_repeat('a', 200));

        self::assertSame(121, mb_strlen($cell['text']));
        self::assertSame(200, mb_strlen($cell['title']));
    }

    private function column(string $family): Column
    {
        return new Column('c', 1, 'varchar(10)', $family, true, null, false, false);
    }
}
