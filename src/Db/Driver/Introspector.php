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

    public function schema(string $catalog): Schema;

    /**
     * @return list<array{name: string, tables: int, bytes: int}>
     */
    public function databases(): array;
}
