<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\RowKey;
use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\Table;
use Cobalt\Db\ServerConnection;
use Cobalt\Db\Write\RowEditor;
use Cobalt\Db\Write\RowForm;
use Cobalt\Db\WriteFailed;
use Cobalt\Http\HttpException;
use Cobalt\Http\Request;
use Cobalt\Http\Response;

/**
 * Insert, edit and delete one row. Every row is addressed by its primary key, and the key is
 * re-validated against the table model before it reaches SQL.
 */
final class RowController extends Controller
{
    /**
     * @param array<string, string> $params
     */
    public function create(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $form = new RowForm($table);

        return $this->renderForm($server, $request, $catalog, $table, $form->fields(), [], false);
    }

    /**
     * @param array<string, string> $params
     */
    public function store(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $form = new RowForm($table);
        $result = $form->values($request->post, false);

        if ($result['errors'] === []) {
            try {
                (new RowEditor($server->pdo(), $table, $server->driver()))->insert($result['values']);

                return $this->backToGrid($request, $catalog, $table, 'inserted');
            } catch (WriteFailed $failed) {
                return $this->renderForm(
                    $server,
                    $request,
                    $catalog,
                    $table,
                    $form->fields($request->post),
                    $result['errors'],
                    false,
                    null,
                    $failed->messageKey(),
                    422,
                    $request->post,
                );
            }
        }

        return $this->renderForm(
            $server,
            $request,
            $catalog,
            $table,
            $form->fields($request->post),
            $result['errors'],
            false,
            null,
            null,
            422,
            $request->post,
        );
    }

    /**
     * @param array<string, string> $params
     */
    public function edit(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $key = $this->key($table, (string) ($params['key'] ?? ''));
        $row = (new RowEditor($server->pdo(), $table, $server->driver()))->find($key);

        if ($row === null) {
            throw new HttpException(404, 'Row not found');
        }

        return $this->renderForm($server, $request, $catalog, $table, (new RowForm($table))->fields($row, true), [], true, $key);
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $key = $this->key($table, (string) ($params['key'] ?? ''));
        $editor = new RowEditor($server->pdo(), $table, $server->driver());

        if ($editor->find($key) === null) {
            throw new HttpException(404, 'Row not found');
        }

        $form = new RowForm($table);
        $result = $form->values($request->post, true);

        if ($result['errors'] === []) {
            try {
                $editor->update($key, $result['values']);

                if (isset($request->post['continue'])) {
                    return Response::redirect(
                        $this->tableUrl($request, $catalog, $table->name)
                        . '/row/' . rawurlencode(RowKey::encode($key)) . '?msg=updated',
                    );
                }

                return $this->backToGrid($request, $catalog, $table, 'updated');
            } catch (WriteFailed $failed) {
                return $this->renderForm(
                    $server,
                    $request,
                    $catalog,
                    $table,
                    $form->fields($request->post, true),
                    $result['errors'],
                    true,
                    $key,
                    $failed->messageKey(),
                    422,
                    $request->post,
                );
            }
        }

        return $this->renderForm(
            $server,
            $request,
            $catalog,
            $table,
            $form->fields($request->post, true),
            $result['errors'],
            true,
            $key,
            null,
            422,
            $request->post,
        );
    }

    /**
     * @param array<string, string> $params
     */
    /**
     * @param array<string, string> $params
     */
    public function duplicate(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $key = $this->key($table, (string) ($params['key'] ?? ''));

        try {
            (new RowEditor($server->pdo(), $table, $server->driver()))->duplicate($key);
        } catch (WriteFailed $failed) {
            return $this->backToGrid($request, $catalog, $table, $failed->messageKey());
        }

        return $this->backToGrid($request, $catalog, $table, 'duplicated');
    }

    public function confirmDelete(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $key = $this->key($table, (string) ($params['key'] ?? ''));
        $row = (new RowEditor($server->pdo(), $table, $server->driver()))->find($key);

        if ($row === null) {
            throw new HttpException(404, 'Row not found');
        }

        return $this->renderDelete($server, $request, $catalog, $table, $key, $row);
    }

    /**
     * @param array<string, string> $params
     */
    public function destroy(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $key = $this->key($table, (string) ($params['key'] ?? ''));
        $editor = new RowEditor($server->pdo(), $table, $server->driver());
        $row = $editor->find($key);

        if ($row === null) {
            throw new HttpException(404, 'Row not found');
        }

        try {
            $editor->delete($key);

            return $this->backToGrid($request, $catalog, $table, 'deleted');
        } catch (WriteFailed $failed) {
            return $this->renderDelete($server, $request, $catalog, $table, $key, $row, $failed->messageKey(), 422);
        }
    }

    /**
     * @param list<array<string, mixed>> $fields
     * @param array<string, string> $errors
     * @param array<string, mixed> $posted
     */
    private function renderForm(
        ServerConnection $server,
        Request $request,
        string $catalog,
        Table $table,
        array $fields,
        array $errors,
        bool $isEdit,
        ?array $key = null,
        ?string $formError = null,
        int $status = 200,
        array $posted = [],
    ): Response {
        $rowUrl = $this->tableUrl($request, $catalog, $table->name) . '/row';

        return Response::html($this->view->render('browse/row_form.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'table' => $table,
            'fields' => $fields,
            'errors' => $errors,
            'form_error' => $formError,
            'is_edit' => $isEdit,
            'action' => $isEdit && $key !== null ? $rowUrl . '/' . rawurlencode(RowKey::encode($key)) : $rowUrl,
            'cancel_url' => $this->tableUrl($request, $catalog, $table->name),
            'posted' => $posted,
            'edit_url' => $isEdit && $key !== null ? $rowUrl . '/' . rawurlencode(RowKey::encode($key)) : null,
            'delete_url' => $isEdit && $key !== null ? $rowUrl . '/' . rawurlencode(RowKey::encode($key)) . '/delete' : null,
            'duplicate_url' => $isEdit && $key !== null ? $rowUrl . '/' . rawurlencode(RowKey::encode($key)) . '/duplicate' : null,
        ]), $status);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function renderDelete(
        ServerConnection $server,
        Request $request,
        string $catalog,
        Table $table,
        array $key,
        array $row,
        ?string $formError = null,
        int $status = 200,
    ): Response {
        $url = $this->tableUrl($request, $catalog, $table->name) . '/row/' . rawurlencode(RowKey::encode($key));

        return Response::html($this->view->render('browse/row_delete.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'table' => $table,
            'key' => $key,
            'row' => $row,
            'form_error' => $formError,
            'delete_url' => $url . '/delete',
            'cancel_url' => $this->tableUrl($request, $catalog, $table->name),
        ]), $status);
    }

    /**
     * @param array<string, string|int|float|null> $values
     */
    private function key(Table $table, string $encoded): array
    {
        $values = RowKey::decode($encoded);
        $columns = array_map(
            static fn (Column $column): string => $column->name,
            $table->primaryKeyColumns(),
        );

        if ($values === null || $columns === [] || array_keys($values) !== $columns) {
            throw new HttpException(404, 'Invalid row key');
        }

        return $values;
    }

    private function backToGrid(Request $request, string $catalog, Table $table, string $message): Response
    {
        return Response::redirect(
            $this->tableUrl($request, $catalog, $table->name) . '?msg=' . rawurlencode($message),
        );
    }
}
