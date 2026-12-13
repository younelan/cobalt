<?php

declare(strict_types=1);

namespace Cobalt\Db\Browse;

/**
 * Groups databases into a collapsible tree using "__" as the namespace separator, e.g.
 * shop__orders and shop__users live under "shop". Names without the separator stay at the root.
 */
final class DatabaseTree
{
    public const SEPARATOR = '__';

    /**
     * @param list<array{name: string, tables: int, size: string, bytes: int}> $databases
     * @return list<array<string, mixed>>
     */
    public function build(array $databases): array
    {
        $nodes = [];

        foreach ($databases as $database) {
            $parts = explode(self::SEPARATOR, $database['name']);

            if (count($parts) === 1) {
                $nodes[] = $this->leaf($database, $database['name'], $database['name']);
                continue;
            }

            $this->insert($nodes, $parts, $database, '');
        }

        return $this->sorted($nodes);
    }

    /**
     * @param list<array<string, mixed>> $nodes
     * @param list<string> $parts
     * @param array{name: string, tables: int, size: string, bytes: int} $database
     */
    private function insert(array &$nodes, array $parts, array $database, string $parentPath): void
    {
        $segment = array_shift($parts);

        if ($segment === null || $segment === '') {
            return;
        }

        if ($parts === []) {
            $nodes[] = $this->leaf($database, $segment, $database['name']);
            return;
        }

        $path = $parentPath === '' ? $segment : $parentPath . self::SEPARATOR . $segment;
        $index = null;

        foreach ($nodes as $key => $node) {
            if ($node['type'] === 'group' && $node['path'] === $path) {
                $index = $key;
                break;
            }
        }

        if ($index === null) {
            $nodes[] = [
                'type' => 'group',
                'label' => $segment,
                'path' => $path,
                'children' => [],
                'tables' => 0,
                'bytes' => 0,
                'count' => 0,
            ];
            $index = array_key_last($nodes);
        }

        $nodes[$index]['tables'] += $database['tables'];
        $nodes[$index]['bytes'] += $database['bytes'];
        $nodes[$index]['count']++;

        $this->insert($nodes[$index]['children'], $parts, $database, $path);
    }

    /**
     * @param array{name: string, tables: int, size: string, bytes: int} $database
     * @return array<string, mixed>
     */
    private function leaf(array $database, string $label, string $name): array
    {
        return [
            'type' => 'database',
            'label' => $label,
            'name' => $name,
            'tables' => $database['tables'],
            'size' => $database['size'],
            'bytes' => $database['bytes'],
        ];
    }

    /**
     * @param list<array<string, mixed>> $nodes
     * @return list<array<string, mixed>>
     */
    private function sorted(array $nodes): array
    {
        usort($nodes, static function (array $a, array $b): int {
            if ($a['type'] !== $b['type']) {
                return $a['type'] === 'group' ? -1 : 1;
            }

            return strnatcasecmp((string) $a['label'], (string) $b['label']);
        });

        foreach ($nodes as &$node) {
            if ($node['type'] === 'group') {
                $node['children'] = $this->sorted($node['children']);
                $node['size'] = self::bytes((int) $node['bytes']);
            }
        }

        return $nodes;
    }

    private static function bytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '—';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) $bytes;
        $unit = 0;

        while ($value >= 1024 && $unit < count($units) - 1) {
            $value /= 1024;
            $unit++;
        }

        return ($unit === 0 ? (string) (int) $value : number_format($value, $value < 10 ? 1 : 0)) . ' ' . $units[$unit];
    }
}
