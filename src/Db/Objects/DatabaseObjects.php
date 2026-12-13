<?php

declare(strict_types=1);

namespace Cobalt\Db\Objects;

use PDO;

/**
 * Read-only inventory of the non-table objects phpMyAdmin exposes for a database: views,
 * routines, triggers and events. Definitions are included for inspection.
 */
final class DatabaseObjects
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $driver,
        private readonly string $schema,
    ) {
    }

    /**
     * @return array{views: list<array<string, string>>, routines: list<array<string, string>>, triggers: list<array<string, string>>, events: list<array<string, string>>}
     */
    public function all(): array
    {
        return $this->driver === 'pgsql' ? $this->postgres() : $this->mysql();
    }

    /**
     * @return array{views: list<array<string, string>>, routines: list<array<string, string>>, triggers: list<array<string, string>>, events: list<array<string, string>>}
     */
    private function mysql(): array
    {
        $views = $this->rows(
            'SELECT TABLE_NAME AS name, DEFINER AS definer, SECURITY_TYPE AS security, CHECK_OPTION AS check_option,
                    IS_UPDATABLE AS updatable, VIEW_DEFINITION AS definition
             FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME',
            [$this->schema],
        );
        $routines = $this->rows(
            'SELECT ROUTINE_NAME AS name, ROUTINE_TYPE AS type, DTD_IDENTIFIER AS return_type, DEFINER AS definer,
                    CREATED AS created, ROUTINE_DEFINITION AS definition
             FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ? ORDER BY ROUTINE_TYPE, ROUTINE_NAME',
            [$this->schema],
        );
        $triggers = $this->rows(
            'SELECT TRIGGER_NAME AS name, ACTION_TIMING AS timing, EVENT_MANIPULATION AS event,
                    EVENT_OBJECT_TABLE AS table_name, ACTION_STATEMENT AS definition, DEFINER AS definer, CREATED AS created
             FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ? ORDER BY TRIGGER_NAME',
            [$this->schema],
        );
        $events = $this->rows(
            'SELECT EVENT_NAME AS name, STATUS AS status, EVENT_TYPE AS type, EXECUTE_AT AS execute_at,
                    INTERVAL_VALUE AS interval_value, INTERVAL_FIELD AS interval_field, STARTS AS starts,
                    ENDS AS ends, ON_COMPLETION AS on_completion, DEFINER AS definer, EVENT_DEFINITION AS definition
             FROM information_schema.EVENTS WHERE EVENT_SCHEMA = ? ORDER BY EVENT_NAME',
            [$this->schema],
        );

        return compact('views', 'routines', 'triggers', 'events');
    }

    /**
     * @return array{views: list<array<string, string>>, routines: list<array<string, string>>, triggers: list<array<string, string>>, events: list<array<string, string>>}
     */
    private function postgres(): array
    {
        $views = $this->rows(
            'SELECT table_name AS name, view_definition AS definition, is_updatable AS updatable,
                    check_option AS check_option, NULL AS definer, NULL AS security
             FROM information_schema.views WHERE table_schema = ? ORDER BY table_name',
            [$this->schema],
        );
        $routines = $this->rows(
            "SELECT p.proname AS name,
                    CASE p.prokind WHEN 'p' THEN 'PROCEDURE' ELSE 'FUNCTION' END AS type,
                    pg_catalog.pg_get_function_result(p.oid) AS return_type,
                    pg_catalog.pg_get_userbyid(p.proowner) AS definer,
                    pg_catalog.pg_get_functiondef(p.oid) AS definition,
                    NULL AS created
             FROM pg_catalog.pg_proc p
             JOIN pg_catalog.pg_namespace n ON n.oid = p.pronamespace
             WHERE n.nspname = ? AND p.prokind IN ('f', 'p') ORDER BY p.proname",
            [$this->schema],
        );
        $triggers = $this->rows(
            'SELECT trigger_name AS name, action_timing AS timing, event_manipulation AS event,
                    event_object_table AS table_name, action_statement AS definition,
                    NULL AS definer, NULL AS created
             FROM information_schema.triggers WHERE trigger_schema = ? ORDER BY trigger_name',
            [$this->schema],
        );

        return ['views' => $views, 'routines' => $routines, 'triggers' => $triggers, 'events' => []];
    }

    /**
     * @param list<string> $params
     * @return list<array<string, string>>
     */
    private function rows(string $sql, array $params): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        $rows = [];

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rows[] = array_map(static fn (mixed $value): string => $value === null ? '' : (string) $value, $row);
        }

        return $rows;
    }
}
