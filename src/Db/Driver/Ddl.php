<?php

declare(strict_types=1);

namespace Cobalt\Db\Driver;

use Cobalt\Db\Ddl\DdlStatement;
use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\ForeignKey;
use Cobalt\Db\Schema\Index;
use Cobalt\Db\Schema\Table;

interface Ddl
{
    public function quote(string $identifier): string;

    public function createTable(Table $table): DdlStatement;

    public function dropTable(string $table, ?string $schema = null): DdlStatement;

    public function addColumn(string $table, Column $column, ?string $schema = null, ?string $after = null, bool $first = false): DdlStatement;

    /**
     * @param list<Column> $columns
     */
    public function addColumns(string $table, array $columns, ?string $schema = null): DdlStatement;

    /**
     * @param array{engine?: ?string, collation?: ?string, comment?: ?string} $options
     */
    public function tableOptions(string $table, array $options, ?string $schema = null): DdlStatement;

    public function modifyColumn(string $table, Column $column, ?string $schema = null, ?string $after = null, bool $first = false): DdlStatement;

    public function dropColumn(string $table, string $column, ?string $schema = null): DdlStatement;

    /**
     * @param list<string> $columns
     */
    public function dropColumns(string $table, array $columns, ?string $schema = null): DdlStatement;

    public function addIndex(string $table, Index $index, ?string $schema = null): DdlStatement;

    public function dropIndex(string $table, Index $index, ?string $schema = null): DdlStatement;

    public function addForeignKey(string $table, ForeignKey $foreignKey, ?string $schema = null): DdlStatement;

    public function dropForeignKey(string $table, ForeignKey $foreignKey, ?string $schema = null): DdlStatement;

    public function defaultLiteral(string $default): string;
}
