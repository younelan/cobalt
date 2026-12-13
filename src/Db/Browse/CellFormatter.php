<?php

declare(strict_types=1);

namespace Cobalt\Db\Browse;

use Cobalt\Db\Schema\Column;
use Cobalt\Db\TypeClassifier;

/**
 * Turns a raw database value into something safe and readable in a grid cell.
 */
final class CellFormatter
{
    private const MAX_TEXT = 120;
    private const MAX_TITLE = 400;

    /**
     * @return array{text: string, class: string, title: string}
     */
    public function format(Column $column, mixed $value): array
    {
        if ($value === null) {
            return ['text' => 'NULL', 'class' => 'cell--null', 'title' => ''];
        }

        $isBinary = $column->family === TypeClassifier::BINARY || !mb_check_encoding((string) $value, 'UTF-8');

        if ($isBinary) {
            return [
                'text' => sprintf('[binary %s]', $this->bytes(strlen((string) $value))),
                'class' => 'cell--binary',
                'title' => '',
            ];
        }

        $text = (string) $value;

        if ($text === '') {
            return ['text' => "''", 'class' => 'cell--empty', 'title' => ''];
        }

        $class = match ($column->family) {
            TypeClassifier::NUMBER => 'cell--num',
            TypeClassifier::BOOLEAN => 'cell--bool',
            TypeClassifier::DATE => 'cell--date',
            TypeClassifier::JSON => 'cell--json',
            default => '',
        };

        if ($column->family === TypeClassifier::BOOLEAN) {
            $text = $text === '1' ? 'true' : 'false';
        }

        return [
            'text' => $this->truncate($text, self::MAX_TEXT),
            'class' => $class,
            'title' => $this->truncate($text, self::MAX_TITLE),
        ];
    }

    private function truncate(string $text, int $limit): string
    {
        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        return mb_substr($text, 0, $limit) . '…';
    }

    private function bytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB'];
        $value = (float) $bytes;
        $unit = 0;

        while ($value >= 1024 && $unit < count($units) - 1) {
            $value /= 1024;
            $unit++;
        }

        return ($unit === 0 ? (string) (int) $value : number_format($value, 1)) . ' ' . $units[$unit];
    }
}
