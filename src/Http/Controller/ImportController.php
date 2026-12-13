<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\Write\RowEditor;
use Cobalt\Db\WriteFailed;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use PDOException;

/**
 * CSV import: the header row names the columns, each following row becomes a row. The whole
 * file runs in one transaction, so a bad row leaves the table untouched.
 */
final class ImportController extends Controller
{
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const MAX_ROWS = 5000;

    /**
     * @param array<string, string> $params
     */
    public function form(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;

        return $this->render($server, $request, $catalog, $table);
    }

    /**
     * @param array<string, string> $params
     */
    public function run(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $upload = $request->files['file'] ?? null;

        if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return $this->render($server, $request, $catalog, $table, 'Choose a CSV file to import.', 422);
        }

        $path = (string) ($upload['tmp_name'] ?? '');
        $size = (int) ($upload['size'] ?? 0);

        if ($path === '' || !is_readable($path)) {
            return $this->render($server, $request, $catalog, $table, 'The upload could not be read.', 422);
        }

        if ($size > self::MAX_BYTES) {
            return $this->render($server, $request, $catalog, $table, 'Files are limited to 5 MB.', 422);
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return $this->render($server, $request, $catalog, $table, 'The upload could not be read.', 422);
        }

        $headers = fgetcsv($handle, 0, ',', '"', '');

        if ($headers === false || $headers === [null]) {
            fclose($handle);

            return $this->render($server, $request, $catalog, $table, 'The file has no header row.', 422);
        }

        $headers = array_map(static fn (mixed $value): string => trim((string) $value), $headers);
        $headers[0] = ltrim($headers[0], "\u{FEFF}");
        $mapping = [];

        foreach ($headers as $index => $name) {
            $column = $name !== '' ? $table->column($name) : null;

            if ($column === null) {
                fclose($handle);

                return $this->render(
                    $server,
                    $request,
                    $catalog,
                    $table,
                    sprintf('Unknown column in the header: %s.', $name),
                    422,
                );
            }

            $mapping[$index] = $column;
        }

        $pdo = $server->pdo();
        $editor = new RowEditor($pdo, $table, $server->driver());
        $inserted = 0;
        $line = 1;
        $pdo->beginTransaction();

        try {
            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $line++;

                if ($row === [null]) {
                    continue;
                }

                $values = [];
                $empty = true;

                foreach ($mapping as $index => $column) {
                    $raw = (string) ($row[$index] ?? '');
                    $empty = $empty && $raw === '';
                    $values[$column->name] = $raw === '' && $column->nullable ? null : $raw;
                }

                if ($empty) {
                    continue;
                }

                $editor->insert($values);
                $inserted++;

                if ($inserted >= self::MAX_ROWS) {
                    break;
                }
            }

            $pdo->commit();
        } catch (WriteFailed|PDOException $failed) {
            $pdo->rollBack();
            fclose($handle);

            return $this->render(
                $server,
                $request,
                $catalog,
                $table,
                sprintf('Row %d was rejected: %s', $line, $failed->getMessage()),
                422,
            );
        }

        fclose($handle);

        return $this->render($server, $request, $catalog, $table, null, 200, $inserted);
    }

    /**
     * @param array<string, string> $params
     */
    private function render($server, Request $request, string $catalog, $table, ?string $error = null, int $status = 200, ?int $imported = null): Response
    {
        $base = $this->tableUrl($request, $catalog, $table->name);

        return Response::html($this->view->render('browse/import.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'table' => $table,
            'error' => $error,
            'imported' => $imported,
            'back_url' => $base,
            'import_url' => $base . '/import',
        ]), $status);
    }
}
