<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\Db\Schema\Column;
use Cobalt\Db\Schema\Index;
use Cobalt\Db\Schema\IndexPart;
use Cobalt\Db\Schema\Table;
use Cobalt\Db\Write\RowForm;
use PHPUnit\Framework\TestCase;

final class RowFormTest extends TestCase
{
    public function testFieldsMatchColumnKinds(): void
    {
        $fields = array_column((new RowForm($this->table()))->fields(), null, 'name');

        self::assertSame('text', $fields['email']['kind']);
        self::assertSame('select', $fields['active']['kind']);
        self::assertSame('select', $fields['status']['kind']);
        self::assertSame('textarea', $fields['note']['kind']);
        self::assertSame(['1', '0'], $fields['active']['options']);
        self::assertSame(['draft', 'paid'], $fields['status']['options']);
        self::assertTrue($fields['email']['required']);
        self::assertFalse($fields['status']['required']);
    }

    public function testEditMakesAutoIncrementReadOnly(): void
    {
        $fields = array_column((new RowForm($this->table()))->fields(['id' => '3'], true), null, 'name');

        self::assertSame('readonly', $fields['id']['kind']);
    }

    public function testRequiredColumnRejectsEmptyValue(): void
    {
        $result = (new RowForm($this->table()))->values(['email' => '  ', 'active' => '1'], false);

        self::assertSame('required', $result['errors']['email']);
        self::assertArrayNotHasKey('email', $result['values']);
    }

    public function testNullCheckboxWins(): void
    {
        $result = (new RowForm($this->table()))->values([
            'email' => 'a@x.com',
            'name' => 'ignored',
            'null_name' => '1',
            'active' => '1',
        ], false);

        self::assertArrayHasKey('name', $result['values']);
        self::assertNull($result['values']['name']);
    }

    public function testUseDefaultOmitsColumn(): void
    {
        $result = (new RowForm($this->table()))->values([
            'email' => 'a@x.com',
            'active' => '0',
            'default_active' => '1',
        ], false);

        self::assertArrayNotHasKey('active', $result['values']);
    }

    public function testUpdateOnlyTouchesSubmittedColumns(): void
    {
        $result = (new RowForm($this->table()))->values(['name' => 'New'], true);

        self::assertSame(['name' => 'New'], $result['values']);
    }

    public function testAutoIncrementIsOmittedWhenEmptyOrOnUpdate(): void
    {
        $form = new RowForm($this->table());

        self::assertArrayNotHasKey('id', $form->values(['id' => '', 'email' => 'a@x.com'], false)['values']);
        self::assertArrayNotHasKey('id', $form->values(['id' => '99', 'email' => 'a@x.com'], true)['values']);
        self::assertSame('99', $form->values(['id' => '99', 'email' => 'a@x.com'], false)['values']['id']);
    }

    private function table(): Table
    {
        return new Table(
            name: 'customers',
            schema: 'shop',
            engine: 'InnoDB',
            rows: 0,
            bytes: 0,
            comment: '',
            columns: [
                new Column('id', 1, 'int unsigned', 'number', false, null, true, false),
                new Column('email', 2, 'varchar(190)', 'text', false, null, false, false),
                new Column('name', 3, 'varchar(120)', 'text', true, null, false, false),
                new Column('active', 4, 'tinyint(1)', 'boolean', false, '1', false, false),
                new Column('status', 5, "enum('draft','paid')", 'enum', false, 'draft', false, false),
                new Column('note', 6, 'text', 'text', true, null, false, false),
            ],
            indexes: [new Index('PRIMARY', true, 'BTREE', [new IndexPart('id')])],
            foreignKeys: [],
        );
    }
}
