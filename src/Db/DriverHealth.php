<?php

declare(strict_types=1);

namespace Cobalt\Db;

/**
 * Detects a driver that crashes PHP on connect. A marker is written before connecting and
 * removed on success; if a marker from another process is still there, that process died and
 * the driver is suspended for a while instead of crashing again.
 */
final class DriverHealth
{
    public function __construct(
        private readonly string $path,
        private readonly int $ttl = 600,
    ) {
    }

    public function isSuspended(): bool
    {
        $data = $this->read();

        if ($data === null) {
            return false;
        }

        if (($data['state'] ?? '') === 'suspended') {
            if ((int) ($data['time'] ?? 0) + $this->ttl > time()) {
                return true;
            }

            $this->clear();

            return false;
        }

        // A pending attempt owned by another process means that process never finished.
        if ((int) ($data['pid'] ?? 0) !== getmypid()) {
            $this->write('suspended');

            return true;
        }

        return false;
    }

    public function begin(): void
    {
        $this->write('pending');
    }

    public function success(): void
    {
        $this->clear();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function read(): ?array
    {
        if (!is_file($this->path)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($this->path), true);

        return is_array($data) ? $data : null;
    }

    private function write(string $state): void
    {
        $directory = dirname($this->path);

        if (!is_dir($directory)) {
            @mkdir($directory, 0o775, true);
        }

        @file_put_contents($this->path, json_encode([
            'state' => $state,
            'pid' => getmypid(),
            'time' => time(),
        ]), LOCK_EX);
    }

    private function clear(): void
    {
        @unlink($this->path);
    }
}
