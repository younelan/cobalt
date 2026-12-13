<?php

declare(strict_types=1);

namespace Cobalt\Db\Ddl;

use RuntimeException;

/**
 * The requested DDL cannot be built from the submitted form. The message is a translation key
 * and is shown back to the user.
 */
final class DdlException extends RuntimeException
{
}
