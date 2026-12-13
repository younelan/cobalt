<?php

declare(strict_types=1);

namespace Cobalt\Db\Write;

use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\Table;
use Cobalt\Db\TypeClassifier;

/**
 * Builds the field list for a row form from column metadata, and turns the submitted form back
 * into column values. Nothing here touches the database.
 */
final class RowForm
{
    public function __construct(private readonly Table $table)
    {
    }

    /**
     * @param array<string, mixed> $row
     * @return list<array{
     *     name: string,
     *     type: string,
     *     kind: string,
     *     value: string,
     *     options: list<string>,
     *     nullable: bool,
     *     has_default: bool,
     *     required: bool,
     *     note: string
     * }>
     */
    public function fields(array $row = [], bool $isEdit = false): array
    {
        $fields = [];

        foreach ($this->table->columns as $column) {
            $value = $row[$column->name] ?? '';

            if (is_bool($value)) {
                $value = $value ? '1' : '0';
            }

            $kind = 'text';
            $note = '';

            if ($column->generated) {
                $kind = 'readonly';
                $note = 'Generated column; it is computed by the database.';
            } elseif ($column->family === TypeClassifier::BINARY) {
                $kind = 'readonly';
                $note = 'Binary editing is not available yet.';
            } elseif ($column->autoIncrement && $isEdit) {
                $kind = 'readonly';
                $note = 'Auto-increment value.';
            } elseif ($column->autoIncrement) {
                $note = 'Leave empty to let the database assign a value.';
            } elseif ($column->family === TypeClassifier::BOOLEAN) {
                $kind = 'select';
            } elseif ($column->family === TypeClassifier::ENUM) {
                $kind = 'select';
            } elseif ($column->family === TypeClassifier::SET) {
                $note = 'Comma-separated list.';
            } elseif ($column->family === TypeClassifier::TEXT || $column->family === TypeClassifier::JSON) {
                // Only real TEXT-family columns get a textarea; varchar and char stay single-line.
                $kind = preg_match('/^(tiny|medium|long)?text\b|^json/i', $column->rawType) === 1
                    ? 'textarea'
                    : 'text';
            }

            $fields[] = [
                'name' => $column->name,
                'type' => $column->rawType,
                'kind' => $kind,
                'value' => (string) $value,
                'is_null' => array_key_exists($column->name, $row) && $row[$column->name] === null,
                'options' => $this->options($column),
                'nullable' => $column->nullable,
                'has_default' => $column->default !== null,
                'required' => !$column->nullable && $column->default === null && !$column->autoIncrement && !$column->generated,
                'note' => $note,
            ];
        }

        return $fields;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{values: array<string, mixed>, errors: array<string, string>}
     */
    public function values(array $input, bool $isEdit): array
    {
        $values = [];
        $errors = [];

        foreach ($this->table->columns as $column) {
            if ($column->generated || $column->family === TypeClassifier::BINARY) {
                continue;
            }

            $name = $column->name;

            if ($column->autoIncrement) {
                $value = (string) ($input[$name] ?? '');

                if ($isEdit || $value === '') {
                    continue;
                }

                $values[$name] = $value;
                continue;
            }

            $present = array_key_exists($name, $input)
                || isset($input['null_' . $name])
                || isset($input['default_' . $name]);

            // On update, a field the form did not submit is left untouched rather than cleared.
            if ($isEdit && !$present) {
                continue;
            }

            if ($column->nullable && isset($input['null_' . $name])) {
                $values[$name] = null;
                continue;
            }

            if (!$isEdit && $column->default !== null && isset($input['default_' . $name])) {
                continue;
            }

            $value = $input[$name] ?? '';
            $value = is_array($value) ? implode(',', array_map('strval', $value)) : (string) $value;

            // An empty field on insert means "let the database decide" (default or NULL), not
            // "write an empty string" — which is invalid for JSON/date columns.
            if (!$isEdit && trim($value) === '' && ($column->nullable || $column->default !== null)) {
                continue;
            }

            if ($column->default === null && !$column->nullable && trim($value) === '') {
                $errors[$name] = 'required';
                continue;
            }

            $values[$name] = $value;
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * @return list<string>
     */
    private function options(Column $column): array
    {
        if ($column->family === TypeClassifier::BOOLEAN) {
            return ['1', '0'];
        }

        if ($column->family !== TypeClassifier::ENUM) {
            return [];
        }

        if (preg_match('/^enum\((.*)\)$/is', $column->rawType, $match) !== 1) {
            return [];
        }

        preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/s", $match[1], $values);

        return array_map(
            static fn (string $value): string => str_replace(["\\'", '\\\\'], ["'", '\\'], $value),
            $values[1],
        );
    }
}
