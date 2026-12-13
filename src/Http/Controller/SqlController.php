<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\DatabaseError;
use Cobalt\Db\ServerConnection;
use Cobalt\Db\Sql\SqlResult;
use Cobalt\Db\Sql\SqlRunner;
use Cobalt\Db\Sql\SqlSafety;
use Cobalt\Db\Sql\ValueDisplay;
use Cobalt\Http\Request;
use Cobalt\Http\Response;

final class SqlController extends Controller
{
    private const HISTORY_KEY = 'sql_history';
    private const HISTORY_LIMIT = 10;

    /**
     * @param array<string, string> $params
     */
    public function index(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $database = (string) ($request->query['database'] ?? '');

        if (!in_array($database, $this->catalogs($server), true)) {
            $database = '';
        }

        return $this->render($server, $request, [
            'database' => $database,
            'sql' => (string) ($request->query['sql'] ?? ''),
        ]);
    }

    public function run(Request $request, array $params = []): Response
    {
        $server = $this->connect($request);

        if ($server instanceof Response) {
            return $server;
        }

        $sql = trim((string) ($request->post['sql'] ?? ''));
        $database = (string) ($request->post['database'] ?? '');

        if (!in_array($database, $this->catalogs($server), true)) {
            $database = '';
        }

        if ($sql === '') {
            return $this->render($server, $request, [
                'database' => $database,
                'sql' => '',
                'error' => 'Enter a statement.',
            ]);
        }

        if (SqlSafety::isDestructive($sql) && (string) ($request->post['confirm'] ?? '') !== '1') {
            return $this->render($server, $request, [
                'database' => $database,
                'sql' => $sql,
                'destructive' => $sql,
            ]);
        }

        if ($database !== '') {
            $server->pdo()->exec('USE `' . str_replace('`', '``', $database) . '`');
        }

        $result = (new SqlRunner($server->pdo()))->run($sql);
        $this->record($sql, $result);
        $errorKey = null;

        if ($result->error !== null) {
            $errorKey = DatabaseError::key(
                $server->driver()->key(),
                $result->errorSqlState,
                $result->errorDriverCode,
                $result->error,
            );
        }

        return $this->render($server, $request, [
            'database' => $database,
            'sql' => $sql,
            'result' => $result,
            'error_key' => $errorKey,
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function render(ServerConnection $server, Request $request, array $data): Response
    {
        $result = $data['result'] ?? null;
        $display = new ValueDisplay();
        $rows = [];

        if ($result instanceof SqlResult) {
            foreach ($result->rows as $row) {
                $rows[] = array_map(static fn (mixed $value): array => $display->format($value), $row);
            }
        }

        return Response::html($this->view->render('sql/index.html.twig', [
            'server' => $this->serverInfo($server),
            'catalogs' => $this->catalogs($server),
            'database' => $data['database'] ?? '',
            'sql' => $data['sql'] ?? '',
            'error' => $data['error'] ?? null,
            'result' => $result,
            'destructive' => $data['destructive'] ?? null,
            'error_key' => $data['error_key'] ?? null,
            'rows' => $rows,
            'history' => $_SESSION[self::HISTORY_KEY] ?? [],
        ]));
    }

    private function record(string $sql, SqlResult $result): void
    {
        $history = $_SESSION[self::HISTORY_KEY] ?? [];
        $history = is_array($history) ? $history : [];

        array_unshift($history, [
            'sql' => $sql,
            'time' => date('H:i:s'),
            'duration' => $result->durationMs,
            'failed' => $result->error !== null,
            'summary' => $result->error !== null
                ? 'error'
                : ($result->hasRows() ? count($result->rows) . ' rows' : $result->affected . ' affected'),
        ]);

        $_SESSION[self::HISTORY_KEY] = array_slice($history, 0, self::HISTORY_LIMIT);
    }
}
