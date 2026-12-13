<?php

declare(strict_types=1);

namespace Cobalt\Db;

use PDOException;
use RuntimeException;

/**
 * A rejected insert/update/delete, with a reason the form can explain.
 */
final class WriteFailed extends RuntimeException
{
    public const DUPLICATE = 'duplicate';
    public const FOREIGN_KEY = 'foreign_key';
    public const REFERENCED = 'referenced';
    public const NOT_NULL = 'not_null';
    public const TOO_LONG = 'too_long';
    public const OUT_OF_RANGE = 'out_of_range';
    public const UNKNOWN = 'unknown';

    private function __construct(
        public readonly string $reason,
        public readonly ?string $detail,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function fromPdo(PDOException $error): self
    {
        $code = (int) ($error->errorInfo[1] ?? 0);
        $message = $error->getMessage();
        $state = (string) ($error->errorInfo[0] ?? '');

        $byState = match ($state) {
            '23505' => [self::DUPLICATE, self::match('/Key \(([^)]+)\)=/', $message) ?? self::match('/constraint "([^"]+)"/', $message)],
            '23503' => [
                str_contains($message, 'still referenced') ? self::REFERENCED : self::FOREIGN_KEY,
                self::match('/constraint "([^"]+)"/', $message),
            ],
            '23502' => [self::NOT_NULL, self::match('/column "([^"]+)"/', $message)],
            '22001' => [self::TOO_LONG, self::match('/column "([^"]+)"/', $message)],
            '22003' => [self::OUT_OF_RANGE, null],
            default => null,
        };

        if ($byState !== null) {
            return new self($byState[0], $byState[1], $message);
        }

        [$reason, $detail] = match ($code) {
            1062 => [self::DUPLICATE, self::match("/for key '([^']+)'/i", $message)],
            1452 => [self::FOREIGN_KEY, self::match('/CONSTRAINT `([^`]+)`/', $message)],
            1451 => [self::REFERENCED, self::match('/CONSTRAINT `([^`]+)`/', $message)],
            1048 => [self::NOT_NULL, self::match("/Column '([^']+)' cannot be null/i", $message)],
            1406 => [self::TOO_LONG, self::match("/Data too long for column '([^']+)'/i", $message)],
            1264 => [self::OUT_OF_RANGE, self::match("/Out of range value for column '([^']+)'/i", $message)],
            default => [self::UNKNOWN, null],
        };

        return new self($reason, $detail, $message);
    }

    public function messageKey(): string
    {
        return match ($this->reason) {
            self::DUPLICATE => 'A row with that value already exists.',
            self::FOREIGN_KEY => 'The referenced row does not exist.',
            self::REFERENCED => 'This row is referenced by other rows, so it cannot be deleted.',
            self::NOT_NULL => 'A required column cannot be empty.',
            self::TOO_LONG => 'The value is too long for its column.',
            self::OUT_OF_RANGE => 'The value is out of range for its column.',
            default => 'The database rejected the change.',
        };
    }

    private static function match(string $pattern, string $subject): ?string
    {
        return preg_match($pattern, $subject, $matches) === 1 ? $matches[1] : null;
    }
}
