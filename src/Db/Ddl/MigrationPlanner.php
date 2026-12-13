<?php

declare(strict_types=1);

namespace Cobalt\Db\Ddl;

use Cobalt\Db\Driver\Ddl as DdlGrammar;
use Cobalt\Db\Compare\ColumnDiff;
use Cobalt\Db\Compare\ForeignKeyDiff;
use Cobalt\Db\Compare\IndexDiff;
use Cobalt\Db\Compare\SchemaDiff;
use Cobalt\Db\Compare\TableDiff;
use Cobalt\Db\Schema\Table;

/**
 * Turns a schema diff into statements that make the right-hand database match the left-hand one.
 * Destructive statements are flagged so the UI can ask before applying them (M7).
 */
final class MigrationPlanner
{
    public function __construct(private readonly DdlGrammar $ddl = new MySqlDdl())
    {
    }

    /**
     * @param list<string>|null $only restrict to these table names
     * @return list<DdlStatement>
     */
    public function statements(SchemaDiff $diff, ?array $only = null, ?string $targetSchema = null): array
    {
        $statements = [];

        foreach ($diff->tables as $table) {
            if ($only !== null && !in_array($table->name, $only, true)) {
                continue;
            }

            $target = $targetSchema ?? $table->right?->schema ?? $table->left?->schema ?? '';

            foreach ($this->forTable($table, $target) as $statement) {
                $statements[] = $statement;
            }
        }

        return $statements;
    }

    /**
     * @return list<DdlStatement>
     */
    private function forTable(TableDiff $table, string $target): array
    {
        if ($table->status === TableDiff::MISSING_RIGHT && $table->left !== null) {
            return [$this->ddl->createTable($this->retarget($table->left, $target))];
        }

        if ($table->status === TableDiff::MISSING_LEFT) {
            return [$this->ddl->dropTable($table->name, $target)];
        }

        if ($table->status === TableDiff::IDENTICAL) {
            return [];
        }

        $statements = [];

        foreach ($table->columns as $column) {
            if ($column->status === ColumnDiff::MISSING_RIGHT && $column->left !== null) {
                $statements[] = $this->ddl->addColumn($table->name, $column->left, $target);
            } elseif ($column->status === ColumnDiff::MISSING_LEFT && $column->right !== null) {
                $statements[] = $this->ddl->dropColumn($table->name, $column->right->name, $target);
            } elseif ($column->status === ColumnDiff::CHANGED && $column->left !== null) {
                $statements[] = $this->ddl->modifyColumn($table->name, $column->left, $target);
            }
        }

        foreach ($table->indexes as $index) {
            if ($index->status === IndexDiff::MISSING_RIGHT && $index->left !== null) {
                $statements[] = $this->ddl->addIndex($table->name, $index->left, $target);
            } elseif ($index->status === IndexDiff::MISSING_LEFT && $index->right !== null) {
                $statements[] = $this->ddl->dropIndex($table->name, $index->right, $target);
            } elseif ($index->status === IndexDiff::CHANGED && $index->left !== null && $index->right !== null) {
                $statements[] = $this->ddl->dropIndex($table->name, $index->right, $target);
                $statements[] = $this->ddl->addIndex($table->name, $index->left, $target);
            }
        }

        foreach ($table->foreignKeys as $foreignKey) {
            if ($foreignKey->status === ForeignKeyDiff::MISSING_RIGHT && $foreignKey->left !== null) {
                $statements[] = $this->ddl->addForeignKey($table->name, $foreignKey->left, $target);
            } elseif ($foreignKey->status === ForeignKeyDiff::MISSING_LEFT && $foreignKey->right !== null) {
                $statements[] = $this->ddl->dropForeignKey($table->name, $foreignKey->right, $target);
            } elseif ($foreignKey->status === ForeignKeyDiff::CHANGED && $foreignKey->left !== null && $foreignKey->right !== null) {
                $statements[] = $this->ddl->dropForeignKey($table->name, $foreignKey->right, $target);
                $statements[] = $this->ddl->addForeignKey($table->name, $foreignKey->left, $target);
            }
        }

        return $statements;
    }

    private function retarget(Table $table, string $schema): Table
    {
        return new Table(
            $table->name,
            $schema,
            $table->engine,
            $table->rows,
            $table->bytes,
            $table->comment,
            $table->columns,
            $table->indexes,
            $table->foreignKeys,
        );
    }
}
