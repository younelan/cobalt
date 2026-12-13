<?php

declare(strict_types=1);

namespace Cobalt\Db\Import;

/**
 * Splits a SQL script into statements without executing it. Handles quoted strings, comments,
 * MySQL DELIMITER directives and PostgreSQL dollar-quoted bodies.
 */
final class SqlScriptParser
{
    /**
     * @return list<string>
     */
    public function parse(string $sql): array
    {
        $sql = ltrim($sql, "\xEF\xBB\xBF");
        $statements = [];
        $buffer = '';
        $delimiter = ';';
        $quote = null;
        $lineComment = false;
        $blockComment = false;
        $dollarTag = null;
        $lineStart = true;
        $length = strlen($sql);
        $index = 0;

        while ($index < $length) {
            if ($lineStart && trim($buffer) === '' && preg_match('/^DELIMITER[ \t]+(\S+)[ \t]*\r?$/i', substr($sql, $index, strcspn($sql, "\r\n", $index)), $match) === 1) {
                $delimiter = $match[1];
                $index += strcspn($sql, "\r\n", $index);
                if ($index < $length && $sql[$index] === "\r") {
                    $index++;
                }
                if ($index < $length && $sql[$index] === "\n") {
                    $index++;
                }
                $lineStart = true;
                $buffer = '';
                continue;
            }

            $character = $sql[$index];

            if ($lineComment) {
                if ($character === "\n") {
                    $lineComment = false;
                    $lineStart = true;
                }
                $index++;
                continue;
            }

            if ($blockComment) {
                if ($character === '*' && ($sql[$index + 1] ?? '') === '/') {
                    $blockComment = false;
                    $index += 2;
                    continue;
                }
                if ($character === "\n") {
                    $lineStart = true;
                }
                $index++;
                continue;
            }

            if ($dollarTag !== null) {
                if (substr($sql, $index, strlen($dollarTag)) === $dollarTag) {
                    $buffer .= $dollarTag;
                    $index += strlen($dollarTag);
                    $dollarTag = null;
                    continue;
                }

                $buffer .= $character;
                if ($character === "\n") {
                    $lineStart = true;
                }
                $index++;
                continue;
            }

            if ($quote !== null) {
                $buffer .= $character;

                if ($character === '\\' && $quote !== '`') {
                    if ($index + 1 < $length) {
                        $buffer .= $sql[$index + 1];
                        $index += 2;
                        continue;
                    }
                }

                if ($character === $quote) {
                    if (($sql[$index + 1] ?? '') === $quote) {
                        $buffer .= $sql[$index + 1];
                        $index += 2;
                        continue;
                    }

                    $quote = null;
                }

                if ($character === "\n") {
                    $lineStart = true;
                }
                $index++;
                continue;
            }

            if ($character === '-' && ($sql[$index + 1] ?? '') === '-') {
                $lineComment = true;
                $index += 2;
                continue;
            }

            if ($character === '#') {
                $lineComment = true;
                $index++;
                continue;
            }

            if ($character === '/' && ($sql[$index + 1] ?? '') === '*') {
                $blockComment = true;
                $index += 2;
                continue;
            }

            if ($character === "'" || $character === '"' || $character === '`') {
                $quote = $character;
                $buffer .= $character;
                $index++;
                $lineStart = false;
                continue;
            }

            if ($character === '$' && preg_match('/^\$[A-Za-z0-9_]*\$/', substr($sql, $index, 32), $match) === 1 && $match[0] !== $delimiter) {
                $dollarTag = $match[0];
                $buffer .= $dollarTag;
                $index += strlen($dollarTag);
                $lineStart = false;
                continue;
            }

            if (substr($sql, $index, strlen($delimiter)) === $delimiter) {
                $statement = trim($buffer);

                if ($statement !== '') {
                    $statements[] = $statement;
                }

                $buffer = '';
                $index += strlen($delimiter);
                $lineStart = false;
                continue;
            }

            $buffer .= $character;
            $lineStart = $character === "\n";
            $index++;
        }

        $statement = trim($buffer);

        if ($statement !== '') {
            $statements[] = $statement;
        }

        return $statements;
    }
}
