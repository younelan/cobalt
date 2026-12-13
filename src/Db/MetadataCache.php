<?php

declare(strict_types=1);

namespace Cobalt\Db;

use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\ForeignKey;
use Cobalt\Db\Schema\Index;
use Cobalt\Db\Schema\IndexPart;
use Cobalt\Db\Schema\Schema;
use Cobalt\Db\Schema\Table;

/**
 * Short-lived cache of introspected schemas. DDL paths call forget()/clear() so the UI never
 * shows a structure that was just changed.
 */
final class MetadataCache
{
    /** @param list<class-string> $allowedClasses */
    public function __construct(
        private readonly string $directory,
        private readonly int $ttl = 30,
        private readonly array $allowedClasses = [
            Schema::class,
            Table::class,
            Column::class,
            Index::class,
            IndexPart::class,
            ForeignKey::class,
        ],
    ) {
    }

    public function remember(string $key, callable $factory): mixed
    {
        $file = $this->path($key);

        if (is_file($file) && (time() - (int) filemtime($file)) <= $this->ttl) {
            $cached = @unserialize(
                (string) file_get_contents($file),
                ['allowed_classes' => $this->allowedClasses],
            );

            if ($cached instanceof Schema) {
                return $cached;
            }
        }

        $value = $factory();

        if (!is_dir($this->directory)) {
            @mkdir($this->directory, 0o775, true);
        }

        @file_put_contents($file, serialize($value), LOCK_EX);

        return $value;
    }

    public function forget(string $key): void
    {
        @unlink($this->path($key));
    }

    public function clear(): void
    {
        foreach (glob($this->directory . '/*.cache') ?: [] as $file) {
            @unlink($file);
        }
    }

    private function path(string $key): string
    {
        return $this->directory . '/' . hash('sha256', $key) . '.cache';
    }
}
