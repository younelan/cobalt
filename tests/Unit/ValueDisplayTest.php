<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\Sql\ValueDisplay;
use PHPUnit\Framework\TestCase;

final class ValueDisplayTest extends TestCase
{
    public function testNullAndEmptyAreDistinct(): void
    {
        $display = new ValueDisplay();

        self::assertSame('NULL', $display->format(null)['text']);
        self::assertSame("''", $display->format('')['text']);
        self::assertSame('cell--empty', $display->format('')['class']);
    }

    public function testNumbersAreRightAligned(): void
    {
        $cell = (new ValueDisplay())->format(42);

        self::assertSame('42', $cell['text']);
        self::assertSame('cell--num', $cell['class']);
    }

    public function testBinaryStringsAreSummarised(): void
    {
        $cell = (new ValueDisplay())->format("\xFF\xFE\x00");

        self::assertSame('[binary 3 B]', $cell['text']);
        self::assertSame('cell--binary', $cell['class']);
    }

    public function testLongValuesAreTruncatedWithAFullTitle(): void
    {
        $cell = (new ValueDisplay())->format(str_repeat('x', 500));

        self::assertSame(121, mb_strlen($cell['text']));
        self::assertSame(401, mb_strlen($cell['title']));
    }
}
