<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\Query\QueryBuilderParser;
use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\ForeignKey;
use Cobalt\Db\Schema\Schema;
use Cobalt\Db\Schema\Table;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class QueryBuilderParserTest extends TestCase
{
    public function testMapsFieldsCriteriaSortAndLimit(): void
    {
        $spec = (new QueryBuilderParser($this->schema()))->parse(
            'SELECT `customers`.`email` AS `customers.email`'
            . ' FROM `db`.`customers` AS `customers`'
            . ' WHERE (`customers`.`id` > 1)'
            . ' ORDER BY `customers`.`email` DESC LIMIT 10',
        );

        self::assertSame(['customers'], $spec['tables']);
        self::assertSame('all', $spec['match']);
        self::assertSame(10, $spec['limit']);
        self::assertCount(2, $spec['fields']);
        self::assertSame('email', $spec['fields'][0]['column']);
        self::assertSame('id', $spec['fields'][1]['column']);
        self::assertFalse($spec['fields'][1]['show']);
        self::assertSame('> 1', $spec['fields'][1]['criteria']);
        self::assertSame('desc', $spec['fields'][0]['sort']);
    }

    public function testMapsForeignKeyJoin(): void
    {
        $spec = (new QueryBuilderParser($this->schema()))->parse(
            'SELECT `orders`.`id` AS `orders.id`, `customers`.`email` AS `customers.email`'
            . ' FROM `db`.`customers` AS `customers`'
            . ' INNER JOIN `db`.`orders` AS `orders` ON `orders`.`customer_id` = `customers`.`id`'
            . ' LIMIT 50',
        );

        self::assertSame(['customers', 'orders'], $spec['tables']);
        self::assertCount(1, $spec['joins']);
        self::assertSame('orders', $spec['joins'][0]['from']);
        self::assertSame('customers', $spec['joins'][0]['to']);
        self::assertSame('orders|fk_orders_customer|customers', $spec['joins'][0]['key']);
    }

    public function testMapsCustomJoinsEvenWithoutAForeignKey(): void
    {
        $spec = (new QueryBuilderParser($this->schema()))->parse(
            'SELECT `customers`.`email` AS `customers.email`, `orders`.`order_no` AS `orders.order_no`'
            . ' FROM `db`.`customers` AS `customers`'
            . ' LEFT JOIN `db`.`orders` AS `orders` ON `customers`.`email` = `orders`.`order_no`'
            . ' LIMIT 5',
        );

        self::assertCount(1, $spec['joins']);
        self::assertSame('customers', $spec['joins'][0]['from']);
        self::assertSame('orders', $spec['joins'][0]['to']);
        self::assertStringStartsWith('custom|', $spec['joins'][0]['key']);
    }

    public function testMapsUnqualifiedJoinAsInner(): void
    {
        $spec = (new QueryBuilderParser($this->schema()))->parse(
            'SELECT u.* FROM `db`.`customers` AS `u`'
            . ' JOIN `db`.`orders` AS `o` ON `u`.`id` = `o`.`customer_id` LIMIT 5',
        );

        self::assertSame('INNER', $spec['joins'][0]['type']);
        self::assertNotSame('', $spec['joins'][0]['key']);
    }

    public function testMapsTableWildcard(): void
    {
        $spec = (new QueryBuilderParser($this->schema()))->parse(
            'SELECT u.* FROM `db`.`customers` AS `u` LIMIT 5',
        );

        self::assertCount(2, $spec['fields']);
        self::assertSame('id', $spec['fields'][0]['column']);
        self::assertSame('email', $spec['fields'][1]['column']);
    }

    public function testRejectsNonSelectAndExpressions(): void
    {
        $parser = new QueryBuilderParser($this->schema());

        $this->expectException(RuntimeException::class);
        $parser->parse('UPDATE customers SET email = \'x\'');
    }

    private function schema(): Schema
    {
        $customers = new Table('customers', 'db', 'InnoDB', 0, 0, '', [
            new Column('id', 0, 'int', 'number', false, null, true, false),
            new Column('email', 1, 'varchar(100)', 'text', false, null, false, false),
        ], [], []);
        $orders = new Table('orders', 'db', 'InnoDB', 0, 0, '', [
            new Column('id', 0, 'int', 'number', false, null, true, false),
            new Column('customer_id', 1, 'int', 'number', false, null, false, false),
            new Column('order_no', 2, 'int', 'number', false, null, false, false),
        ], [], [
            new ForeignKey('fk_orders_customer', ['customer_id'], 'db', 'customers', ['id'], 'CASCADE', 'RESTRICT'),
        ]);

        return new Schema('db', 'db', [$customers, $orders]);
    }
}
