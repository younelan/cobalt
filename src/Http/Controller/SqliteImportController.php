<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\Import\SqliteImporter;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use PDO;
use PDOException;

final class SqliteImportController extends Controller
{
    private const MAX_BYTES = 25 * 1024 * 1024;
    private const TTL = 1800;
    private const SESSION_KEY = 'sqlite_imports';

    public function form(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;

        return $this->renderForm($server, $request, $catalog);
    }

    public function preview(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $upload = $request->files['file'] ?? null;

        if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return $this->renderForm($server, $request, $catalog, 'Choose a SQLite file to import.', 422);
        }

        $source = (string) ($upload['tmp_name'] ?? '');
        $size = (int) ($upload['size'] ?? 0);

        if ($source === '' || !is_readable($source)) {
            return $this->renderForm($server, $request, $catalog, 'The upload could not be read.', 422);
        }

        if ($size > self::MAX_BYTES) {
            return $this->renderForm($server, $request, $catalog, 'SQLite files are limited to 25 MB.', 422);
        }

        $directory = dirname(__DIR__, 3) . '/storage/cache/import';

        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
            return $this->renderForm($server, $request, $catalog, 'The import storage directory is not writable.', 500);
        }

        $token = bin2hex(random_bytes(16));
        $path = $directory . '/' . $token . '.sqlite';

        if (!copy($source, $path)) {
            return $this->renderForm($server, $request, $catalog, 'The upload could not be stored.', 500);
        }

        try {
            $sqlite = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $schema = $this->currentSchema($server, $catalog) ?? $catalog;
            $summary = (new SqliteImporter($sqlite, $server, $catalog, $schema))->summary();
        } catch (PDOException $failed) {
            @unlink($path);

            return $this->renderForm($server, $request, $catalog, 'The SQLite file could not be read: ' . $failed->getMessage(), 422);
        }

        if ($summary === []) {
            @unlink($path);

            return $this->renderForm($server, $request, $catalog, 'The SQLite file has no tables.', 422);
        }

        $_SESSION[self::SESSION_KEY][$token] = [
            'catalog' => $catalog,
            'schema' => $schema,
            'filename' => (string) ($upload['name'] ?? 'import.sqlite'),
            'file' => $path,
            'time' => time(),
        ];

        return $this->renderPreview($server, $request, $catalog, $token, $summary);
    }

    public function apply(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $token = (string) ($request->post['token'] ?? '');
        $pending = $_SESSION[self::SESSION_KEY][$token] ?? null;

        if (!is_array($pending) || ($pending['catalog'] ?? null) !== $catalog || (time() - (int) $pending['time']) > self::TTL) {
            return $this->renderForm($server, $request, $catalog, 'This SQLite import has expired. Upload the file again.', 422);
        }

        $path = (string) $pending['file'];

        if ((string) ($request->post['confirm'] ?? '') !== '1') {
            try {
                $sqlite = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                $summary = (new SqliteImporter($sqlite, $server, $catalog, (string) $pending['schema']))->summary();
                return $this->renderPreview($server, $request, $catalog, $token, $summary, 'Confirm the import before applying it.', 422);
            } catch (\Throwable $failed) {
                return $this->renderForm($server, $request, $catalog, 'SQLite import failed: ' . $failed->getMessage(), 422);
            }
        }

        try {
            $sqlite = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $importer = new SqliteImporter($sqlite, $server, $catalog, (string) $pending['schema']);
            $summary = $importer->summary();
            $importer->import(array_map(static fn (array $table): string => $table['name'], $summary));
        } catch (\Throwable $failed) {
            @unlink($path);
            unset($_SESSION[self::SESSION_KEY][$token]);

            return $this->renderForm($server, $request, $catalog, 'SQLite import failed: ' . $failed->getMessage(), 422);
        }

        @unlink($path);
        unset($_SESSION[self::SESSION_KEY][$token]);
        $this->cache?->clear();

        return Response::redirect($request->url('/databases/' . rawurlencode($catalog) . '?msg=sqlite_imported'));
    }

    private function renderForm($server, Request $request, string $catalog, ?string $error = null, int $status = 200): Response
    {
        $base = '/databases/' . rawurlencode($catalog);

        return Response::html($this->view->render('browse/import_sqlite.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'error' => $error,
            'back_url' => $request->url($base),
            'preview_url' => $request->url($base . '/import-sqlite/preview'),
            'max_mb' => self::MAX_BYTES / 1024 / 1024,
        ]), $status);
    }

    /**
     * @param list<array{name: string, rows: int, columns: int}> $summary
     */
    private function renderPreview($server, Request $request, string $catalog, string $token, array $summary, ?string $error = null, int $status = 200): Response
    {
        $base = '/databases/' . rawurlencode($catalog);

        return Response::html($this->view->render('browse/import_sqlite_preview.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'token' => $token,
            'summary' => $summary,
            'error' => $error,
            'apply_url' => $request->url($base . '/import-sqlite/apply'),
            'back_url' => $request->url($base),
        ]), $status);
    }
}
