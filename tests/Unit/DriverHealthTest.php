<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\DriverHealth;
use PHPUnit\Framework\TestCase;

final class DriverHealthTest extends TestCase
{
    private string $path = '';

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/cobalt-health-' . bin2hex(random_bytes(4)) . '.json';
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
    }

    public function testFreshHealthIsNotSuspended(): void
    {
        self::assertFalse((new DriverHealth($this->path))->isSuspended());
    }

    public function testOwnPendingAttemptIsNotACrash(): void
    {
        $health = new DriverHealth($this->path);
        $health->begin();

        self::assertFalse($health->isSuspended());

        $health->success();
        self::assertFalse($health->isSuspended());
    }

    public function testPendingAttemptFromAnotherProcessSuspends(): void
    {
        file_put_contents($this->path, json_encode(['state' => 'pending', 'pid' => 999999, 'time' => time()]));
        $health = new DriverHealth($this->path);

        self::assertTrue($health->isSuspended());

        $data = json_decode((string) file_get_contents($this->path), true);
        self::assertSame('suspended', $data['state']);
    }

    public function testSuspensionExpires(): void
    {
        file_put_contents($this->path, json_encode(['state' => 'suspended', 'pid' => 1, 'time' => time() - 3600]));

        self::assertFalse((new DriverHealth($this->path, 600))->isSuspended());
        self::assertFileDoesNotExist($this->path);
    }
}
