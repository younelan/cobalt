<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\Browse\CellFormatter;
use Cobalt\Db\RowKey;
use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\Table;
use Cobalt\Db\Write\RowEditor;
use Cobalt\Db\WriteFailed;
use Cobalt\Http\HttpException;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use Throwable;

/**
 * JSON endpoints for the browse grid: inline cell updates and bulk row operations.
 */
final class GridController extends Controller
{
    /**
     * @param array<string, string> $params
     */
    public function cell(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $columnName = (string) ($request->post['column'] ?? '');
        $column = $table->column($columnName);

        if ($column === null) {
            return Response::json(['ok' => false, 'message' => 'Unknown column.'], 422);
        }

        if ($column->generated) {
            return Response::json(['ok' => false, 'message' => 'Generated columns cannot be edited.'], 422);
        }

        $key = $this->key($table, (string) ($request->post['key'] ?? ''));
        $useDefault = ($request->post['use_default'] ?? '') === '1';
        $isNull = ($request->post['is_null'] ?? '') === '1';
        $value = $useDefault || $isNull ? null : (string) ($request->post['value'] ?? '');
        $editor = new RowEditor($server->pdo(), $table, $server->driver());

        if ($editor->find($key) === null) {
            return Response::json(['ok' => false, 'message' => 'This row no longer exists.'], 404);
        }

        try {
            $editor->updateCell($key, $columnName, $value, $useDefault);
        } catch (WriteFailed $failed) {
            return Response::json([
                'ok' => false,
                'message' => $failed->messageKey(),
                'detail' => $failed->getMessage(),
            ], 422);
        }

        $row = $editor->find($key);
        $raw = $row[$columnName] ?? null;
        $formatted = (new CellFormatter())->format($column, $raw);

        return Response::json([
            'ok' => true,
            'text' => $formatted['text'],
            'class' => $formatted['class'],
            'title' => $formatted['title'],
            'value' => is_scalar($raw) && mb_check_encoding((string) $raw, 'UTF-8') ? (string) $raw : '',
            'is_null' => $raw === null,
        ]);
    }

    /**
     * @param array<string, string> $params
     */
    public function bulkDelete(Request $request, array $params = []): Response
    {
        return $this->bulk($request, $params, true);
    }

    /**
     * @param array<string, string> $params
     */
    public function bulkDuplicate(Request $request, array $params = []): Response
    {
        return $this->bulk($request, $params, false);
    }

    /**
     * @param array<string, string> $params
     */
    private function bulk(Request $request, array $params, bool $delete): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $keys = array_values(array_filter(
            array_map(static fn (mixed $key): string => is_string($key) ? $key : '', (array) ($request->post['keys'] ?? [])),
        ));

        if ($keys === []) {
            return Response::json(['ok' => false, 'message' => 'Select at least one row.'], 422);
        }

        $editor = new RowEditor($server->pdo(), $table, $server->driver());
        $pdo = $server->pdo();
        $pdo->beginTransaction();

        try {
            foreach ($keys as $encoded) {
                $key = $this->key($table, $encoded);

                if ($delete) {
                    $editor->delete($key);
                } else {
                    $editor->duplicate($key);
                }
            }

            $pdo->commit();
        } catch (WriteFailed $failed) {
            $pdo->rollBack();

            return Response::json(['ok' => false, 'message' => $failed->messageKey(), 'detail' => $failed->getMessage()], 422);
        } catch (Throwable $failed) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            return Response::json(['ok' => false, 'message' => $failed->getMessage()], 422);
        }

        return Response::json(['ok' => true, 'count' => count($keys)]);
    }

    /**
     * @param array<string, string|int|float|null> $values
     */
    private function key(Table $table, string $encoded): array
    {
        $values = RowKey::decode($encoded);
        $columns = array_map(static fn (Column $column): string => $column->name, $table->primaryKeyColumns());

        if ($values === null || $columns === [] || array_keys($values) !== $columns) {
            throw new HttpException(404, 'Invalid row key');
        }

        return $values;
    }
}
