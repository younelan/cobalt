<?php

declare(strict_types=1);

namespace Cobalt\Db\Ddl;

use Cobalt\Db\Compare\ColumnDiff;
use Cobalt\Db\Compare\ForeignKeyDiff;
use Cobalt\Db\Compare\IndexDiff;
use Cobalt\Db\Compare\SchemaDiff;
use Cobalt\Db\Compare\TableDiff;

/**
 * Turns a schema diff into statements that make the right-hand database match the left-hand one.
 * Destructive statements are flagged so the UI can ask before applying them (M7).
 */
final class MigrationPlanner
{
    public function __construct(private readonly MySqlDdl $ddl = new MySqlDdl())
    {
    }

    /**
     * @param list<string>|null $only restrict to these table names
     * @return list<DdlStatement>
     */
    public function statements(SchemaDiff $diff, ?array $only = null): array
    {
        $statements = [];

        foreach ($diff->tables as $table) {
            if ($only !== null && !in_array($table->name, $only, true)) {
                continue;
            }

            foreach ($this->forTable($table) as $statement) {
                $statements[] = $statement;
            }
        }

        return $statements;
    }

    /**
     * @return list<DdlStatement>
     */
    private function forTable(TableDiff $table): array
    {
        if ($table->status === TableDiff::MISSING_RIGHT && $table->left !== null) {
            return [$this->ddl->createTable($table->left)];
        }

        if ($table->status === TableDiff::MISSING_LEFT) {
            return [$this->ddl->dropTable($table->name)];
        }

        if ($table->status === TableDiff::IDENTICAL) {
            return [];
        }

        $statements = [];

        foreach ($table->columns as $column) {
            if ($column->status === ColumnDiff::MISSING_RIGHT && $column->left !== null) {
                $statements[] = $this->ddl->addColumn($table->name, $column->left);
            } elseif ($column->status === ColumnDiff::MISSING_LEFT && $column->right !== null) {
                $statements[] = $this->ddl->dropColumn($table->name, $column->right->name);
            } elseif ($column->status === ColumnDiff::CHANGED && $column->left !== null) {
                $statements[] = $this->ddl->modifyColumn($table->name, $column->left);
            }
        }

        foreach ($table->indexes as $index) {
            if ($index->status === IndexDiff::MISSING_RIGHT && $index->left !== null) {
                $statements[] = $this->ddl->addIndex($table->name, $index->left);
            } elseif ($index->status === IndexDiff::MISSING_LEFT && $index->right !== null) {
                $statements[] = $this->ddl->dropIndex($table->name, $index->right);
            } elseif ($index->status === IndexDiff::CHANGED && $index->left !== null && $index->right !== null) {
                $statements[] = $this->ddl->dropIndex($table->name, $index->right);
                $statements[] = $this->ddl->addIndex($table->name, $index->left);
            }
        }

        foreach ($table->foreignKeys as $foreignKey) {
            if ($foreignKey->status === ForeignKeyDiff::MISSING_RIGHT && $foreignKey->left !== null) {
                $statements[] = $this->ddl->addForeignKey($table->name, $foreignKey->left);
            } elseif ($foreignKey->status === ForeignKeyDiff::MISSING_LEFT && $foreignKey->right !== null) {
                $statements[] = $this->ddl->dropForeignKey($table->name, $foreignKey->right);
            } elseif ($foreignKey->status === ForeignKeyDiff::CHANGED && $foreignKey->left !== null && $foreignKey->right !== null) {
                $statements[] = $this->ddl->dropForeignKey($table->name, $foreignKey->right);
                $statements[] = $this->ddl->addForeignKey($table->name, $foreignKey->left);
            }
        }

        return $statements;
    }
}
