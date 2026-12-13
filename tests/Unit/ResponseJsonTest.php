<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Http\Response;
use PHPUnit\Framework\TestCase;

final class ResponseJsonTest extends TestCase
{
    public function testInvalidUtf8IsSubstitutedInsteadOfThrowing(): void
    {
        $response = Response::json(['ok' => true, 'value' => "\xFFinvalid"]);
        self::assertSame(200, $response->status());
        self::assertStringContainsString('application/json', $response->headers()['Content-Type']);
        self::assertNotFalse(json_decode($response->body(), true));
    }
}
