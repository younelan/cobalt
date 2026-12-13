<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\Driver\MySqlDriver;
use Cobalt\Db\Query\QueryBuilder;
use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\ForeignKey;
use Cobalt\Db\Schema\Schema;
use Cobalt\Db\Schema\Table;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class QueryBuilderTest extends TestCase
{
    public function testBuildsSelectWithJoinCriteriaSortAndLimit(): void
    {
        $result = $this->builder()->build([
            'tables' => ['orders', 'customers'],
            'fields' => [
                ['table' => 'orders', 'column' => 'id', 'show' => '1', 'sort' => 'desc'],
                ['table' => 'customers', 'column' => 'email', 'show' => '1', 'criteria' => "LIKE '%example%'"],
            ],
            'match' => 'all',
            'limit' => 25,
        ]);

        $sql = $result['sql'];
        self::assertStringContainsString('FROM `app`.`orders` AS `orders`', $sql);
        self::assertStringContainsString('INNER JOIN `app`.`customers` AS `customers` ON `orders`.`customer_id` = `customers`.`id`', $sql);
        self::assertStringContainsString("WHERE (`customers`.`email` LIKE '%example%')", $sql);
        self::assertStringContainsString('ORDER BY `orders`.`id` DESC', $sql);
        self::assertStringContainsString('LIMIT 25', $sql);
        self::assertSame(['orders.id', 'customers.email'], $result['columns']);
    }

    public function testMatchAnyCombinesCriteriaWithOr(): void
    {
        $sql = $this->builder()->build([
            'tables' => ['customers', 'orders'],
            'fields' => [
                ['table' => 'customers', 'column' => 'email', 'show' => '1', 'criteria' => "LIKE '%a%'"],
                ['table' => 'orders', 'column' => 'total', 'show' => '1', 'criteria' => '> 10'],
            ],
            'match' => 'any',
        ])['sql'];

        self::assertStringContainsString(' OR ', $sql);
        self::assertStringContainsString('(`orders`.`total` > 10)', $sql);
    }

    public function testCalculatedFields(): void
    {
        $sql = $this->builder()->build([
            'tables' => ['customers', 'orders'],
            'fields' => [
                ['alias' => 'label', 'show' => '1', 'expression' => json_encode([
                    'kind' => 'concat',
                    'parts' => [
                        ['field' => ['table' => 'customers', 'column' => 'email']],
                        ['text' => ' — '],
                        ['field' => ['table' => 'orders', 'column' => 'id']],
                    ],
                ])],
                ['alias' => 'rounded', 'show' => '1', 'expression' => [
                    'kind' => 'round',
                    'field' => ['table' => 'orders', 'column' => 'total'],
                    'decimals' => 2,
                ]],
                ['alias' => 'flag', 'show' => '1', 'expression' => [
                    'kind' => 'case',
                    'field' => ['table' => 'orders', 'column' => 'total'],
                    'operator' => '>',
                    'value' => '10',
                    'then' => 'big',
                    'else' => 'small',
                ]],
            ],
        ])['sql'];

        self::assertStringContainsString("CONCAT(`customers`.`email`, ' — ', `orders`.`id`) AS `label`", $sql);
        self::assertStringContainsString('ROUND(`orders`.`total`, 2) AS `rounded`', $sql);
        self::assertStringContainsString("CASE WHEN `orders`.`total` > 10 THEN 'big' ELSE 'small' END AS `flag`", $sql);
    }

    public function testCountRowsSummary(): void
    {
        $sql = $this->builder()->build([
            'tables' => ['customers'],
            'fields' => [
                ['table' => 'customers', 'column' => '*', 'aggregate' => 'COUNT', 'show' => '1'],
            ],
        ])['sql'];

        self::assertStringContainsString('COUNT(*) AS `count`', $sql);
    }

    public function testNestedFilterGroupsBuildAllAndAny(): void
    {
        $sql = $this->builder()->build([
            'tables' => ['customers', 'orders'],
            'fields' => [['table' => 'customers', 'column' => 'email', 'show' => '1']],
            'filters' => [
                'match' => 'all',
                'rules' => [
                    ['kind' => 'rule', 'table' => 'customers', 'column' => 'email', 'operator' => 'LIKE', 'value' => '%example%'],
                    ['kind' => 'group', 'match' => 'any', 'rules' => [
                        ['kind' => 'rule', 'table' => 'orders', 'column' => 'total', 'operator' => '>', 'value' => '10'],
                        ['kind' => 'rule', 'table' => 'orders', 'column' => 'total', 'operator' => 'IS NULL', 'value' => ''],
                    ]],
                ],
            ],
        ])['sql'];

        self::assertStringContainsString("WHERE (`customers`.`email` LIKE '%example%') AND ((`orders`.`total` > 10) OR (`orders`.`total` IS NULL))", $sql);
    }

    public function testAggregatesDistinctJoinsAndHaving(): void
    {
        $result = $this->builder()->build([
            'tables' => ['customers', 'orders'],
            'distinct' => '1',
            'fields' => [
                ['table' => 'customers', 'column' => 'email', 'show' => '1'],
                ['table' => 'customers', 'column' => 'id', 'show' => '1', 'aggregate' => 'COUNT', 'criteria' => '> 0', 'sort' => 'desc'],
            ],
            'joins' => [[
                'from' => 'orders',
                'columns' => ['customer_id'],
                'to' => 'customers',
                'toColumns' => ['id'],
                'type' => 'LEFT',
            ]],
            'match' => 'all',
        ]);

        $sql = $result['sql'];
        self::assertStringContainsString('SELECT DISTINCT', $sql);
        self::assertStringContainsString('COUNT(`customers`.`id`)', $sql);
        self::assertStringContainsString('LEFT JOIN `app`.`orders`', $sql);
        self::assertStringContainsString('GROUP BY `customers`.`email`', $sql);
        self::assertStringContainsString('HAVING (COUNT(`customers`.`id`) > 0)', $sql);
        self::assertStringContainsString('ORDER BY COUNT(`customers`.`id`) DESC', $sql);
    }

    public function testUnknownAggregateIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->builder()->build([
            'tables' => ['orders'],
            'fields' => [['table' => 'orders', 'column' => 'id', 'show' => '1', 'aggregate' => 'DROP']],
        ]);
    }

    public function testUnknownColumnsAreRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->builder()->build([
            'tables' => ['orders'],
            'fields' => [['table' => 'orders', 'column' => 'nope', 'show' => '1']],
        ]);
    }

    public function testAtLeastOneVisibleFieldIsRequired(): void
    {
        $this->expectException(RuntimeException::class);
        $this->builder()->build([
            'tables' => ['orders'],
            'fields' => [['table' => 'orders', 'column' => 'id']],
        ]);
    }

    private function builder(): QueryBuilder
    {
        $customers = new Table('customers', 'app', 'InnoDB', 0, 0, '', [
            new Column('id', 1, 'int', 'number', false, null, true, false),
            new Column('email', 2, 'varchar(190)', 'text', false, null, false, false),
        ], [], []);

        $orders = new Table('orders', 'app', 'InnoDB', 0, 0, '', [
            new Column('id', 1, 'int', 'number', false, null, true, false),
            new Column('customer_id', 2, 'int', 'number', false, null, false, false),
            new Column('total', 3, 'decimal(10,2)', 'number', false, null, false, false),
        ], [], [
            new ForeignKey('fk_orders_customer', ['customer_id'], 'app', 'customers', ['id'], 'RESTRICT', 'RESTRICT'),
        ]);

        return new QueryBuilder(new MySqlDriver(), new Schema('app', 'app', [$customers, $orders]));
    }
}
