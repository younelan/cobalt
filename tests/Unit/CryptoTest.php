<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Store\Crypto;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CryptoTest extends TestCase
{
    public function testRoundTrip(): void
    {
        $crypto = new Crypto(random_bytes(32));
        $payload = $crypto->encrypt('s3cret-password');

        self::assertNotSame('s3cret-password', $payload);
        self::assertSame('s3cret-password', $crypto->decrypt($payload));
    }

    public function testTamperedPayloadIsRejected(): void
    {
        $crypto = new Crypto(random_bytes(32));
        $payload = $crypto->encrypt('value');
        $raw = base64_decode($payload, true);
        $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 0xFF);

        self::assertNull($crypto->decrypt(base64_encode($raw)));
    }

    public function testWrongKeyCannotDecrypt(): void
    {
        $payload = (new Crypto(random_bytes(32)))->encrypt('value');

        self::assertNull((new Crypto(random_bytes(32)))->decrypt($payload));
    }

    public function testKeyFileRoundTripAndPermissions(): void
    {
        $path = sys_get_temp_dir() . '/cobalt-key-' . bin2hex(random_bytes(4)) . '.php';
        Crypto::generateKeyFile($path);

        self::assertSame(0o600, fileperms($path) & 0o777);
        $crypto = Crypto::fromFile($path);
        self::assertSame('x', $crypto->decrypt($crypto->encrypt('x')));

        unlink($path);
    }

    public function testMissingKeyFileFailsLoudly(): void
    {
        $this->expectException(RuntimeException::class);
        Crypto::fromFile('/nonexistent/key.php');
    }
}
