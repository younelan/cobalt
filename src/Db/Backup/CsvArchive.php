<?php

declare(strict_types=1);

namespace Cobalt\Db\Backup;

use Cobalt\Db\Driver\Driver;
use Cobalt\Db\Schema\Schema;
use Cobalt\Db\Schema\Table;
use PDO;
use RuntimeException;
use ZipArchive;

/**
 * One CSV per table, packaged in a zip so a database can be exported as a single download.
 */
final class CsvArchive
{
    public function __construct(private readonly PDO $source, private readonly Driver $driver)
    {
    }

    /**
     * @param list<Table> $tables
     */
    public function build(array $tables): string
    {
        $path = tempnam(sys_get_temp_dir(), 'cobalt-csv-');

        if ($path === false) {
            throw new RuntimeException('Could not create the CSV archive.');
        }

        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($path);
            throw new RuntimeException('Could not create the CSV archive.');
        }

        try {
            foreach ($tables as $table) {
                $csv = tempnam(sys_get_temp_dir(), 'cobalt-table-');
                $handle = fopen($csv, 'wb');

                if ($handle === false) {
                    throw new RuntimeException('Could not create a CSV file.');
                }

                $columns = array_values(array_filter($table->columns, static fn ($column): bool => !$column->generated));
                fputcsv($handle, array_map(static fn ($column): string => $column->name, $columns), ',', '"', '');
                $quote = $this->driver->quote(...);
                $columnSql = implode(', ', array_map(static fn ($column): string => $quote($column->name), $columns));
                $statement = $this->source->query(
                    'SELECT ' . $columnSql . ' FROM ' . $quote($table->schema) . '.' . $quote($table->name),
                );

                while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
                    fputcsv($handle, array_values($row), ',', '"', '');
                }

                fclose($handle);
                $zip->addFile($csv, preg_replace('/[^A-Za-z0-9_.-]+/', '_', $table->name) . '.csv');
                register_shutdown_function(static fn () => @unlink($csv));
            }

            $zip->close();
        } catch (\Throwable $error) {
            $zip->close();
            @unlink($path);
            throw $error;
        }

        return $path;
    }
}
