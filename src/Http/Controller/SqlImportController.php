<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\DatabaseError;
use Cobalt\Db\Import\SqlScriptParser;
use Cobalt\Db\Sql\SqlSafety;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use PDOException;
use Throwable;

final class SqlImportController extends Controller
{
    private const MAX_BYTES = 10 * 1024 * 1024;
    private const MAX_STATEMENTS = 20000;
    private const TTL = 1800;
    private const SESSION_KEY = 'sql_imports';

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
            return $this->renderForm($server, $request, $catalog, 'Choose a SQL file to import.', 422);
        }

        $path = (string) ($upload['tmp_name'] ?? '');
        $size = (int) ($upload['size'] ?? 0);

        if ($path === '' || !is_readable($path)) {
            return $this->renderForm($server, $request, $catalog, 'The upload could not be read.', 422);
        }

        if ($size > self::MAX_BYTES) {
            return $this->renderForm($server, $request, $catalog, 'SQL files are limited to 10 MB.', 422);
        }

        $sql = file_get_contents($path);

        if (!is_string($sql)) {
            return $this->renderForm($server, $request, $catalog, 'The upload could not be read.', 422);
        }

        $statements = (new SqlScriptParser())->parse($sql);

        if ($statements === []) {
            return $this->renderForm($server, $request, $catalog, 'The SQL file has no statements.', 422);
        }

        if (count($statements) > self::MAX_STATEMENTS) {
            return $this->renderForm($server, $request, $catalog, 'The SQL file has too many statements.', 422);
        }

        $directory = dirname(__DIR__, 3) . '/storage/cache/import';

        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
            return $this->renderForm($server, $request, $catalog, 'The import storage directory is not writable.', 500);
        }

        $token = bin2hex(random_bytes(16));
        $target = $directory . '/' . $token . '.sql';
        file_put_contents($target, $sql);
        $destructive = 0;

        foreach ($statements as $statement) {
            if (SqlSafety::isDestructive($statement)) {
                $destructive++;
            }
        }

        $_SESSION[self::SESSION_KEY][$token] = [
            'catalog' => $catalog,
            'filename' => (string) ($upload['name'] ?? 'import.sql'),
            'file' => $target,
            'statements' => count($statements),
            'destructive' => $destructive,
            'time' => time(),
        ];

        return $this->renderPreview($server, $request, $catalog, $token, $statements);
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
            return $this->renderForm($server, $request, $catalog, 'This import has expired. Upload the file again.', 422);
        }

        if ((string) ($request->post['confirm'] ?? '') !== '1') {
            $statements = (new SqlScriptParser())->parse((string) file_get_contents((string) $pending['file']));
            return $this->renderPreview($server, $request, $catalog, $token, $statements, 'Confirm the import before applying it.', 422);
        }

        $statements = (new SqlScriptParser())->parse((string) file_get_contents((string) $pending['file']));
        $applied = 0;
        $failed = null;
        $error = null;
        $errorKey = null;
        $quote = $server->driver()->quote(...);
        $pdo = $server->pdo();

        if ($server->driver()->key() === 'mysql') {
            $pdo->exec('USE ' . $quote($catalog));
        }

        try {
            foreach ($statements as $statement) {
                $pdo->exec($statement);
                $applied++;
            }
        } catch (PDOException $exception) {
            $failed = $statement;
            $error = $exception->getMessage();
            $errorKey = DatabaseError::key(
                $server->driver()->key(),
                (string) $exception->getCode(),
                isset($exception->errorInfo[1]) ? (string) $exception->errorInfo[1] : null,
                $error,
            );
        } catch (Throwable $exception) {
            $failed = $statement;
            $error = $exception->getMessage();
        }

        unset($_SESSION[self::SESSION_KEY][$token]);
        @unlink((string) $pending['file']);
        $this->cache?->clear();

        if ($error !== null) {
            return $this->renderPreview($server, $request, $catalog, $token, $statements, $errorKey, 422, $applied, $failed, $error);
        }

        return Response::redirect($request->url('/databases/' . rawurlencode($catalog) . '?msg=sql_imported'));
    }

    private function renderForm($server, Request $request, string $catalog, ?string $error = null, int $status = 200): Response
    {
        $base = '/databases/' . rawurlencode($catalog);

        return Response::html($this->view->render('browse/import_sql.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'error' => $error,
            'back_url' => $request->url($base),
            'preview_url' => $request->url($base . '/import-sql/preview'),
            'max_mb' => self::MAX_BYTES / 1024 / 1024,
        ]), $status);
    }

    /**
     * @param list<string> $statements
     */
    private function renderPreview($server, Request $request, string $catalog, string $token, array $statements, ?string $errorKey = null, int $status = 200, int $applied = 0, ?string $failed = null, ?string $detail = null): Response
    {
        $base = '/databases/' . rawurlencode($catalog);
        $snippets = array_map(
            static fn (string $statement): string => mb_strimwidth($statement, 0, 240, '…'),
            array_slice($statements, 0, 8),
        );

        return Response::html($this->view->render('browse/import_sql_preview.html.twig', [
            'server' => $this->serverInfo($server),
            'catalog' => $catalog,
            'token' => $token,
            'statements' => count($statements),
            'destructive' => array_sum(array_map(static fn (string $statement): int => SqlSafety::isDestructive($statement) ? 1 : 0, $statements)),
            'snippets' => $snippets,
            'error_key' => $errorKey,
            'detail' => $detail,
            'applied' => $applied,
            'failed' => $failed,
            'apply_url' => $request->url($base . '/import-sql/apply'),
            'back_url' => $request->url($base),
        ]), $status);
    }
}
