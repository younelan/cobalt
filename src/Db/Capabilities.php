<?php

declare(strict_types=1);

namespace Cobalt\Db;

/**
 * What a driver can actually do. The UI hides unsupported actions instead of letting them
 * fail at execution time.
 */
final class Capabilities
{
    public function __construct(
        public readonly bool $schemas = false,
        public readonly bool $sequences = false,
        public readonly bool $ddlInTransaction = false,
        public readonly bool $unsignedTypes = true,
        public readonly bool $indexPrefixLength = true,
        public readonly bool $fulltextIndex = true,
        public readonly string $identifierQuote = '`',
        public readonly int $maxIdentifierLength = 64,
    ) {
    }

    public static function postgres(): self
    {
        return new self(
            schemas: true,
            sequences: true,
            ddlInTransaction: true,
            unsignedTypes: false,
            indexPrefixLength: false,
            fulltextIndex: false,
            identifierQuote: '"',
            maxIdentifierLength: 63,
        );
    }

    public static function mysql(): self
    {
        return new self(
            schemas: false,
            sequences: false,
            ddlInTransaction: false,
            unsignedTypes: true,
            indexPrefixLength: true,
            fulltextIndex: true,
            identifierQuote: '`',
            maxIdentifierLength: 64,
        );
    }
}
