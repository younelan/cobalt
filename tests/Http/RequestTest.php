<?php

declare(strict_types=1);

namespace Cobalt\Tests\Http;

use Cobalt\Http\Request;
use PHPUnit\Framework\TestCase;

final class RequestTest extends TestCase
{
    public function testRootDeploymentLeavesPathAlone(): void
    {
        $request = Request::create('GET', '/tables/7', [], '');

        self::assertSame('/tables/7', $request->path);
        self::assertSame('/tables/7', $request->url('/tables/7'));
        self::assertSame('/', $request->url('/'));
    }

    public function testSubdirectoryDeploymentStripsBasePath(): void
    {
        $request = Request::create('GET', '/cobalt/tables/7', [], '/cobalt');

        self::assertSame('/tables/7', $request->path);
        self::assertSame('/cobalt/tables/7', $request->url('/tables/7'));
        self::assertSame('/cobalt/', $request->url('/'));
    }

    public function testBasePathItselfBecomesRoot(): void
    {
        self::assertSame('/', Request::create('GET', '/cobalt', [], '/cobalt')->path);
        self::assertSame('/', Request::create('GET', '/cobalt/', [], '/cobalt')->path);
    }

    public function testQueryStringIsNotPartOfPath(): void
    {
        $request = Request::create('GET', '/tables?page=2&sort=id', [], '/cobalt');

        self::assertSame('/tables', $request->path);
    }

    public function testPartialPrefixIsNotStripped(): void
    {
        self::assertSame('/cobalt2/x', Request::create('GET', '/cobalt2/x', [], '/cobalt')->path);
    }
}
