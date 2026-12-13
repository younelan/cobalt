<?php

declare(strict_types=1);

namespace Cobalt\Db\Sql;

use PDO;
use PDOException;

/**
 * Runs one statement exactly as typed. This is the console: no rewriting, no safety net beyond
 * the user's own credentials.
 */
final class SqlRunner
{
    public const MAX_ROWS = 500;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function run(string $sql): SqlResult
    {
        $started = microtime(true);

        try {
            $statement = $this->pdo->query($sql);
            $columns = [];

            if ($statement !== false) {
                for ($index = 0; $index < $statement->columnCount(); $index++) {
                    $meta = $statement->getColumnMeta($index);
                    $columns[] = is_array($meta) && isset($meta['name']) ? (string) $meta['name'] : 'col' . ($index + 1);
                }
            }

            $rows = [];
            $truncated = false;

            if ($columns !== []) {
                while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
                    if (count($rows) >= self::MAX_ROWS) {
                        $truncated = true;
                        break;
                    }

                    $rows[] = array_values($row);
                }
            }

            return new SqlResult(
                $columns,
                $rows,
                $columns === [] ? (int) ($statement?->rowCount() ?? 0) : 0,
                $this->elapsed($started),
                null,
                $truncated,
            );
        } catch (PDOException $error) {
            return new SqlResult(
                [], [], 0, $this->elapsed($started), $error->getMessage(), false,
                (string) $error->getCode(),
                isset($error->errorInfo[1]) ? (string) $error->errorInfo[1] : null,
            );
        }
    }

    private function elapsed(float $started): float
    {
        return round((microtime(true) - $started) * 1000, 1);
    }
}
