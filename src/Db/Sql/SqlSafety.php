<?php

declare(strict_types=1);

namespace Cobalt\Db\Sql;

use Cobalt\Db\Import\SqlScriptParser;

final class SqlSafety
{
    public static function isDestructive(string $sql): bool
    {
        return self::findings($sql) !== [];
    }

    /**
     * @return list<array{statement: string, kind: string, object: ?string}>
     */
    public static function findings(string $sql): array
    {
        $findings = [];

        foreach ((new SqlScriptParser())->parse($sql) as $statement) {
            $words = self::topLevelWords($statement);

            if ($words === []) {
                continue;
            }

            $kind = self::kind($words);

            if ($kind === null) {
                continue;
            }

            $findings[] = [
                'statement' => $statement,
                'kind' => $kind,
                'object' => self::object($statement, $kind),
            ];
        }

        return $findings;
    }

    /**
     * @param list<string> $words
     */
    private static function kind(array $words): ?string
    {
        $first = $words[0];

        if ($first === 'DROP') {
            return match (true) {
                in_array('DATABASE', $words, true) => 'drop_database',
                in_array('SCHEMA', $words, true) => 'drop_schema',
                in_array('TABLE', $words, true) => 'drop_table',
                default => 'drop_other',
            };
        }

        if ($first === 'TRUNCATE') {
            return 'truncate';
        }

        if ($first === 'REPLACE') {
            return 'replace';
        }

        if ($first === 'ALTER' && in_array('DROP', $words, true)) {
            return 'alter_drop';
        }

        if (in_array($first, ['DELETE', 'UPDATE'], true) && !in_array('WHERE', $words, true)) {
            return $first === 'DELETE' ? 'delete_without_where' : 'update_without_where';
        }

        // WITH ... DELETE/UPDATE is still an unqualified destructive write.
        if ($first === 'WITH') {
            if (in_array('DELETE', $words, true) && !in_array('WHERE', $words, true)) {
                return 'delete_without_where';
            }

            if (in_array('UPDATE', $words, true) && !in_array('WHERE', $words, true)) {
                return 'update_without_where';
            }
        }

        return null;
    }

    private static function object(string $statement, string $kind): ?string
    {
        $pattern = match ($kind) {
            'drop_database' => '/\bdrop\s+database\s+(?:if\s+exists\s+)?([`"[\]\w.$-]+)/i',
            'drop_schema' => '/\bdrop\s+schema\s+(?:if\s+exists\s+)?([`"[\]\w.$-]+)/i',
            'drop_table' => '/\bdrop\s+table\s+(?:if\s+exists\s+)?([`"[\]\w.$-]+)/i',
            'drop_other' => '/\bdrop\s+(?:index|view|user|role|event|trigger|routine)\s+(?:if\s+exists\s+)?([`"[\]\w.$@-]+)/i',
            'truncate' => '/\btruncate\s+(?:table\s+)?([`"[\]\w.$-]+)/i',
            'alter_drop' => '/\balter\s+table\s+([`"[\]\w.$-]+)/i',
            'delete_without_where' => '/\bdelete\s+from\s+([`"[\]\w.$-]+)/i',
            'update_without_where' => '/\bupdate\s+([`"[\]\w.$-]+)/i',
            default => null,
        };

        if ($pattern === null || preg_match($pattern, $statement, $match) !== 1) {
            return null;
        }

        return trim(str_replace(['`', '"', '[', ']'], '', $match[1]));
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
