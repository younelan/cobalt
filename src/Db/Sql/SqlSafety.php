<?php

declare(strict_types=1);

namespace Cobalt\Db\Sql;

final class SqlSafety
{
    public static function isDestructive(string $sql): bool
    {
        $words = self::topLevelWords($sql);

        if ($words === []) {
            return false;
        }

        $first = $words[0];

        if (in_array($first, ['DROP', 'TRUNCATE', 'REPLACE'], true)) {
            return true;
        }

        if ($first === 'ALTER' && in_array('DROP', $words, true)) {
            return true;
        }

        return in_array($first, ['DELETE', 'UPDATE'], true) && !in_array('WHERE', $words, true);
    }

    /**
     * Words at parenthesis depth zero, with comments and quoted strings discarded. This catches
     * "DELETE FROM x WHERE ..." correctly while ignoring WHERE inside a string or subquery.
     *
     * @return list<string>
     */
    private static function topLevelWords(string $sql): array
    {
        $words = [];
        $current = '';
        $depth = 0;
        $length = strlen($sql);

        for ($index = 0; $index < $length; $index++) {
            $char = $sql[$index];

            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $index++;

                while ($index < $length) {
                    if ($sql[$index] === $quote) {
                        if ($index + 1 < $length && $sql[$index + 1] === $quote) {
                            $index += 2;
                            continue;
                        }

                        break;
                    }

                    if ($sql[$index] === '\\' && $quote !== '`') {
                        $index++;
                    }

                    $index++;
                }

                $words[] = ' ';
                continue;
            }

            if ($char === '-' && ($sql[$index + 1] ?? '') === '-') {
                $index = strpos($sql, "\n", $index) ?: $length;
                continue;
            }

            if ($char === '#') {
                $index = strpos($sql, "\n", $index) ?: $length;
                continue;
            }

            if ($char === '/' && ($sql[$index + 1] ?? '') === '*') {
                $end = strpos($sql, '*/', $index + 2);
                $index = $end === false ? $length : $end + 1;
                continue;
            }

            if ($char === '(') {
                $depth++;
                $words[] = ' ';
                continue;
            }

            if ($char === ')') {
                $depth = max(0, $depth - 1);
                $words[] = ' ';
                continue;
            }

            if ($depth === 0 && ctype_alnum($char)) {
                $current .= strtoupper($char);
                continue;
            }

            if ($current !== '') {
                $words[] = $current;
                $current = '';
                $words[] = ' ';
            }
        }

        if ($current !== '') {
            $words[] = $current;
        }

        return array_values(array_filter($words, static fn (string $word): bool => $word !== ' ' && $word !== ''));
    }
}
