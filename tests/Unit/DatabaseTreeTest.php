<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\Browse\DatabaseTree;
use PHPUnit\Framework\TestCase;

final class DatabaseTreeTest extends TestCase
{
    public function testGroupsDatabaseNamesOnDoubleUnderscore(): void
    {
        $tree = (new DatabaseTree())->build([
            ['name' => 'shop__orders', 'tables' => 2, 'size' => '100 B', 'bytes' => 100],
            ['name' => 'shop__users', 'tables' => 1, 'size' => '50 B', 'bytes' => 50],
            ['name' => 'analytics', 'tables' => 4, 'size' => '1.0 MB', 'bytes' => 1048576],
            ['name' => 'app__admin__logs', 'tables' => 1, 'size' => '10 B', 'bytes' => 10],
        ]);

        self::assertSame(['group', 'group', 'database'], array_column($tree, 'type'));
        self::assertSame(['app', 'shop', 'analytics'], array_column($tree, 'label'));

        $shop = $tree[1];
        self::assertSame(2, $shop['count']);
        self::assertSame(3, $shop['tables']);
        self::assertSame(150, $shop['bytes']);
        self::assertSame(['orders', 'users'], array_column($shop['children'], 'label'));
        self::assertSame('shop__orders', $shop['children'][0]['name']);

        $app = $tree[0];
        self::assertSame('admin', $app['children'][0]['label']);
        self::assertSame('logs', $app['children'][0]['children'][0]['label']);
    }

    public function testNamesWithoutSeparatorStayAtTheRoot(): void
    {
        $tree = (new DatabaseTree())->build([
            ['name' => 'information_schema', 'tables' => 0, 'size' => '—', 'bytes' => 0],
            ['name' => 'shop', 'tables' => 1, 'size' => '8 KB', 'bytes' => 8192],
        ]);

        self::assertSame(['database', 'database'], array_column($tree, 'type'));
        self::assertSame(['information_schema', 'shop'], array_column($tree, 'name'));
    }
}
