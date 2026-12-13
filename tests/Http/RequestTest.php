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
        self::assertSame('/index.php/tables/7', $request->url('/tables/7'));
        self::assertSame('/index.php', $request->url('/'));
    }

    public function testSubdirectoryDeploymentStripsBasePath(): void
    {
        $request = Request::create('GET', '/cobalt/tables/7', [], '/cobalt');

        self::assertSame('/tables/7', $request->path);
        self::assertSame('/cobalt/index.php/tables/7', $request->url('/tables/7'));
        self::assertSame('/cobalt/index.php', $request->url('/'));
    }

    public function testPrettyUrlsWhenEnabled(): void
    {
        $request = Request::create('GET', '/cobalt/tables/7', [], '/cobalt', true);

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
        self::assertSame(['page' => '2', 'sort' => 'id'], $request->query);
    }

    public function testPartialPrefixIsNotStripped(): void
    {
        self::assertSame('/cobalt2/x', Request::create('GET', '/cobalt2/x', [], '/cobalt')->path);
    }

    public function testRawPathBypassesTheFrontController(): void
    {
        $request = Request::create('GET', '/', [], '/cobalt');

        self::assertSame('/cobalt/public/app.css', $request->rawPath('/public/app.css'));
    }

    public function testFrontControllerPathIsTreatedAsRoot(): void
    {
        $previous = $_SERVER;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/cobalt/public/index.php';
        $_SERVER['SCRIPT_NAME'] = '/cobalt/public/index.php';

        try {
            $request = Request::fromGlobals();

            self::assertSame('/cobalt/public', $request->basePath);
            self::assertSame('/', $request->path);
        } finally {
            $_SERVER = $previous;
        }
    }

    public function testPathInfoBecomesTheRoute(): void
    {
        $previous = $_SERVER;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/cobalt/index.php/tables/7?page=2';
        $_SERVER['SCRIPT_NAME'] = '/cobalt/index.php';

        try {
            $request = Request::fromGlobals();

            self::assertSame('/cobalt', $request->basePath);
            self::assertSame('/tables/7', $request->path);
        } finally {
            $_SERVER = $previous;
        }
    }

    public function testBasePathDetectedFromScriptName(): void
    {
        $previous = $_SERVER;
        $_SERVER['SCRIPT_NAME'] = '/cobalt/index.php';

        try {
            self::assertSame('/cobalt', Request::detectBasePath());
        } finally {
            $_SERVER = $previous;
        }
    }
}
