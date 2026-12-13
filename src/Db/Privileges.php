<?php

declare(strict_types=1);

namespace Cobalt\Db;

/**
 * What a MySQL user may do, parsed from SHOW GRANTS. PostgreSQL is treated as unrestricted for
 * now (has_table_privilege integration is pending).
 */
final class Privileges
{
    private const ALL = ['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'DROP', 'ALTER', 'INDEX', 'REFERENCES'];

    /**
     * @param list<array{privileges: list<string>, database: ?string, table: ?string}> $rules
     */
    private function __construct(private readonly array $rules)
    {
    }

    /**
     * @param list<array{privileges: list<string>, database: ?string, table: ?string}> $rules
     */
    public static function fromRules(array $rules): self
    {
        return new self($rules);
    }

    /**
     * @param list<string> $grants
     */
    public static function fromMySqlGrants(array $grants): self
    {
        $rules = [];

        foreach ($grants as $line) {
            if (preg_match('/^GRANT (.+?) ON (.+?) TO /i', trim($line), $matches) !== 1) {
                continue;
            }

            $privileges = array_map(
                static fn (string $privilege): string => strtoupper(trim($privilege)),
                explode(',', $matches[1]),
            );

            if ($privileges === ['USAGE']) {
                continue;
            }

            $privileges = in_array('ALL PRIVILEGES', $privileges, true)
                ? self::ALL
                : array_values(array_intersect(self::ALL, $privileges));

            $target = trim($matches[2]);
            $database = null;
            $table = null;

            if ($target === '*.*') {
                $database = null;
            } elseif (preg_match('/^`?([^`.]+)`?\.\*$/', $target, $db) === 1) {
                $database = $db[1];
            } elseif (preg_match('/^`?([^`.]+)`?\.`?([^`]+)`?$/', $target, $parts) === 1) {
                $database = $parts[1];
                $table = $parts[2];
            }

            $rules[] = ['privileges' => $privileges, 'database' => $database, 'table' => $table];
        }

        return new self($rules);
    }

    public function allows(string $privilege, ?string $database, ?string $table): bool
    {
        $privilege = strtoupper($privilege);

        foreach ($this->rules as $rule) {
            if (!in_array($privilege, $rule['privileges'], true)) {
                continue;
            }

            if ($rule['database'] === null) {
                return true;
            }

            if ($rule['database'] !== $database) {
                continue;
            }

            if ($rule['table'] === null || $rule['table'] === $table) {
                return true;
            }
        }

        return false;
    }
}
