<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\Compare\ColumnDiff;
use Cobalt\Db\Compare\ForeignKeyDiff;
use Cobalt\Db\Compare\IndexDiff;
use Cobalt\Db\Compare\TableDiff;
use PHPUnit\Framework\TestCase;

final class TableDiffTest extends TestCase
{
    public function testChangesSummariseColumnsIndexesAndForeignKeys(): void
    {
        $diff = new TableDiff(
            'orders',
            TableDiff::DIFFERENT,
            null,
            null,
            [
                new ColumnDiff('note', ColumnDiff::MISSING_RIGHT, null, null),
                new ColumnDiff('price', ColumnDiff::CHANGED, null, null),
            ],
            [new IndexDiff('idx_note', IndexDiff::MISSING_LEFT, null, null)],
            [new ForeignKeyDiff('fk_customer', ForeignKeyDiff::CHANGED, null, null)],
        );

        $labels = array_column($diff->changes(), 'label');

        self::assertContains('1 column to add', $labels);
        self::assertContains('1 column changed', $labels);
        self::assertContains('1 index to remove', $labels);
        self::assertContains('1 foreign key changed', $labels);
    }

    public function testIdenticalTableHasNoChanges(): void
    {
        $diff = new TableDiff('orders', TableDiff::IDENTICAL, null, null, [], [], []);

        self::assertSame([], $diff->changes());
    }
}
