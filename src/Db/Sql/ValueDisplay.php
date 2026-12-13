<?php

declare(strict_types=1);

namespace Cobalt\Db\Sql;

/**
 * Renders an arbitrary result value for the console grid. No column metadata is available
 * here, so the rules are value-based.
 */
final class ValueDisplay
{
    private const MAX_TEXT = 120;
    private const MAX_TITLE = 400;

    /**
     * @return array{text: string, class: string, title: string}
     */
    public function format(mixed $value): array
    {
        if ($value === null) {
            return ['text' => 'NULL', 'class' => 'cell--null', 'title' => ''];
        }

        if (is_int($value) || is_float($value)) {
            return ['text' => (string) $value, 'class' => 'cell--num', 'title' => ''];
        }

        $text = (string) $value;

        if (!mb_check_encoding($text, 'UTF-8')) {
            return ['text' => sprintf('[binary %d B]', strlen($text)), 'class' => 'cell--binary', 'title' => ''];
        }

        if ($text === '') {
            return ['text' => "''", 'class' => 'cell--empty', 'title' => ''];
        }

        return [
            'text' => $this->truncate($text, self::MAX_TEXT),
            'class' => '',
            'title' => $this->truncate($text, self::MAX_TITLE),
        ];
    }

    private function truncate(string $text, int $limit): string
    {
        return mb_strlen($text) <= $limit ? $text : mb_substr($text, 0, $limit) . '…';
    }
}
