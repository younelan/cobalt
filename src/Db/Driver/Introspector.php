<?php

declare(strict_types=1);

namespace Cobalt\Db\Driver;

use Cobalt\Db\Schema\Schema;

interface Introspector
{
    /**
     * @return list<string>
     */
    public function catalogs(): array;

    /**
     * Schema names to offer for this catalog. Empty when the engine has no separate namespaces.
     *
     * @return list<string>
     */
    public function schemas(string $catalog): array;

    public function schema(string $catalog, ?string $schema = null): Schema;

    /**
     * @return list<array{name: string, tables: int, bytes: int}>
     */
    public function databases(): array;
}
