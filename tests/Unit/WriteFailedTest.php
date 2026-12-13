<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\WriteFailed;
use PDOException;
use PHPUnit\Framework\TestCase;

final class WriteFailedTest extends TestCase
{
    public function testDuplicateKey(): void
    {
        $failed = $this->from(1062, "Duplicate entry 'a@x' for key 'customers.uniq_email'");

        self::assertSame(WriteFailed::DUPLICATE, $failed->reason);
        self::assertSame('customers.uniq_email', $failed->detail);
        self::assertStringContainsString('already exists', $failed->messageKey());
    }

    public function testForeignKey(): void
    {
        $failed = $this->from(1452, 'Cannot add or update a child row: a foreign key constraint fails (`shop`.`orders`, CONSTRAINT `fk_orders_customer` FOREIGN KEY ...)');

        self::assertSame(WriteFailed::FOREIGN_KEY, $failed->reason);
        self::assertSame('fk_orders_customer', $failed->detail);
    }

    public function testReferencedRow(): void
    {
        $failed = $this->from(1451, 'Cannot delete or update a parent row: a foreign key constraint fails (`shop`.`orders`, CONSTRAINT `fk_orders_customer`)');

        self::assertSame(WriteFailed::REFERENCED, $failed->reason);
        self::assertStringContainsString('cannot be deleted', $failed->messageKey());
    }

    public function testNotNull(): void
    {
        $failed = $this->from(1048, "Column 'email' cannot be null");

        self::assertSame(WriteFailed::NOT_NULL, $failed->reason);
        self::assertSame('email', $failed->detail);
    }

    public function testTooLongAndOutOfRange(): void
    {
        self::assertSame(WriteFailed::TOO_LONG, $this->from(1406, "Data too long for column 'name' at row 1")->reason);
        self::assertSame(WriteFailed::OUT_OF_RANGE, $this->from(1264, "Out of range value for column 'age' at row 1")->reason);
    }

    public function testUnknownCodeFallsBack(): void
    {
        $failed = $this->from(9999, 'Something else');

        self::assertSame(WriteFailed::UNKNOWN, $failed->reason);
        self::assertSame('The database rejected the change.', $failed->messageKey());
    }

    private function from(int $code, string $message): WriteFailed
    {
        $error = new PDOException($message);
        $error->errorInfo = ['HY000', $code, $message];

        return WriteFailed::fromPdo($error);
    }
}
