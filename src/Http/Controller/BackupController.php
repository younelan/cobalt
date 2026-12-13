<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\Backup\SqlDumper;
use Cobalt\Db\ServerConnection;
use Cobalt\Http\Request;
use Cobalt\Http\Response;

final class BackupController extends Controller
{
    public function database(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveDatabase($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog] = $resolved;
        $schema = $server->schema($catalog, $this->currentSchema($server, $catalog));

        return $this->stream(
            $server,
            $schema->tables,
            $schema,
            $catalog . '-' . date('Ymd-His') . '.sql',
            $this->options($request),
        );
    }

    public function table(Request $request, array $params = []): Response
    {
        $resolved = $this->resolveTable($request, $params);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        [$server, $catalog, $table] = $resolved;
        $schema = $server->schema($catalog, $this->currentSchema($server, $catalog));

        return $this->stream(
            $server,
            [$table],
            $schema,
            preg_replace('/[^A-Za-z0-9_.-]+/', '_', $table->name) . '-' . date('Ymd-His') . '.sql',
            $this->options($request),
        );
    }

    /**
     * @param list<\Cobalt\Db\Schema\Table> $tables
     * @param array{structure: bool, data: bool} $options
     */
    private function stream(ServerConnection $server, array $tables, $schema, string $filename, array $options): Response
    {
        $pdo = $server->pdo();
        $ddl = $server->ddl();
        $driver = $server->driver()->key();

        return Response::stream(static function () use ($pdo, $ddl, $schema, $driver, $tables, $options): void {
            $dumper = new SqlDumper($pdo, $ddl, $schema, $driver);

            foreach ($dumper->dump($tables, $options['structure'], $options['data']) as $chunk) {
                echo $chunk;
            }
        }, [
            'Content-Type' => 'application/sql; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array{structure: bool, data: bool}
     */
    private function options(Request $request): array
    {
        $structure = ($request->query['structure'] ?? '1') !== '0';
        $data = ($request->query['data'] ?? '1') !== '0';

        if (!$structure && !$data) {
            $structure = true;
            $data = true;
        }

        return ['structure' => $structure, 'data' => $data];
    }
}
