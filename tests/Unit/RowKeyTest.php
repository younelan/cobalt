<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\RowKey;
use PHPUnit\Framework\TestCase;

final class RowKeyTest extends TestCase
{
    public function testSingleColumnRoundTrip(): void
    {
        $decoded = RowKey::decode(RowKey::encode(['id' => 42]));

        self::assertSame(['id' => 42], $decoded);
    }

    public function testCompositeKeyKeepsOrder(): void
    {
        $decoded = RowKey::decode(RowKey::encode(['tenant' => 'acme', 'seq' => 7]));

        self::assertSame(['tenant' => 'acme', 'seq' => 7], $decoded);
        self::assertSame(['tenant', 'seq'], array_keys($decoded ?? []));
    }

    public function testStringValuesWithSeparatorsSurvive(): void
    {
        $values = ['slug' => 'a/b?c=d', 'n' => "quote'and\\backslash"];

        self::assertSame($values, RowKey::decode(RowKey::encode($values)));
    }

    public function testGarbageIsRejected(): void
    {
        self::assertNull(RowKey::decode(''));
        self::assertNull(RowKey::decode('not base64!!'));
        self::assertNull(RowKey::decode(base64_encode('"scalar"')));
    }
}
