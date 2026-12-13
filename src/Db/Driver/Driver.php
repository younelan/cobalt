<?php

declare(strict_types=1);

namespace Cobalt\Db\Driver;

use Cobalt\Db\Capabilities;
use Cobalt\Db\Credentials;
use Cobalt\Db\Server\ServerAdmin;
use Cobalt\Db\Users\UserAdmin;
use PDO;

interface Driver
{
    public function key(): string;

    public function label(): string;

    public function dsn(Credentials $credentials): string;

    public function pdoOptions(): array;

    public function quote(string $identifier): string;

    /**
     * Schema name used for new objects in a catalog.
     */
    public function defaultSchema(?string $catalog): string;

    public function defaultEngine(): string;

    /**
     * Column types offered by forms.
     *
     * @return list<string>
     */
    public function types(): array;

    public function capabilities(): Capabilities;

    public function introspector(PDO $pdo): Introspector;

    public function ddl(): Ddl;

    public function version(PDO $pdo): string;

    public function currentUser(PDO $pdo): string;

    public function userAdmin(PDO $pdo): UserAdmin;

    public function serverAdmin(PDO $pdo): ServerAdmin;

    /**
     * Engine-level table metadata for the structure page (labels => values).
     *
     * @return array<string, string>
     */
    public function tableDetails(PDO $pdo, string $schema, string $table): array;
}
