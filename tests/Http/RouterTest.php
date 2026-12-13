<?php

declare(strict_types=1);

namespace Cobalt\Tests\Http;

use Cobalt\Http\HttpException;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use Cobalt\Http\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testMatchesRoot(): void
    {
        $router = new Router();
        $router->get('/', static fn (): Response => Response::html('root'));

        self::assertSame('root', $router->dispatch(Request::create('GET', '/'))->body());
    }

    public function testPassesNamedParameters(): void
    {
        $router = new Router();
        $router->get('/table/{db}/{table}', static fn (Request $r, array $p): Response => Response::html($p['db'] . '.' . $p['table']));

        $response = $router->dispatch(Request::create('GET', '/table/shop/orders'));

        self::assertSame('shop.orders', $response->body());
    }

    public function testTrailingSlashIsAccepted(): void
    {
        $router = new Router();
        $router->get('/databases', static fn (): Response => Response::html('ok'));

        self::assertSame(200, $router->dispatch(Request::create('GET', '/databases/'))->status());
    }

    public function testUnknownPathThrows404(): void
    {
        $router = new Router();
        $router->get('/', static fn (): Response => Response::html('root'));

        try {
            $router->dispatch(Request::create('GET', '/nope'));
            self::fail('Expected a 404');
        } catch (HttpException $e) {
            self::assertSame(404, $e->status);
        }
    }

    public function testWrongMethodThrows405(): void
    {
        $router = new Router();
        $router->get('/login', static fn (): Response => Response::html('form'));

        try {
            $router->dispatch(Request::create('POST', '/login'));
            self::fail('Expected a 405');
        } catch (HttpException $e) {
            self::assertSame(405, $e->status);
        }
    }
}
