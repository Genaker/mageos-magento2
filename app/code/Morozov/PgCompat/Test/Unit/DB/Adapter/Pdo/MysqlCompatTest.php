<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Adapter\Pdo;

use Magento\Framework\DB\Select;
use Morozov\PgCompat\DB\Adapter\Pdo\MysqlCompat;
use PHPUnit\Framework\TestCase;

class MysqlCompatTest extends TestCase
{
    private MysqlCompat $adapter;

    protected function setUp(): void
    {
        $this->adapter = $this->getMockBuilder(MysqlCompat::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['quote', 'quoteIdentifier', 'query'])
            ->getMock();
        $this->adapter->method('quote')->willReturnCallback(static fn ($v) => "'" . $v . "'");
        $this->adapter->method('quoteIdentifier')->willReturnCallback(static fn ($v) => '`' . $v . '`');
    }

    public function testGetGroupConcatSql(): void
    {
        $this->assertSame(
            "GROUP_CONCAT(sku SEPARATOR ',')",
            (string) $this->adapter->getGroupConcatSql('sku')
        );
        $this->assertSame(
            "GROUP_CONCAT(DISTINCT sku ORDER BY sku SEPARATOR '|')",
            (string) $this->adapter->getGroupConcatSql('sku', '|', 'sku', true)
        );
    }

    public function testGetFieldSql(): void
    {
        $this->assertSame('NULL', (string) $this->adapter->getFieldSql('status', []));
        $this->assertSame('NULL', (string) $this->adapter->getFieldSql('status', ['']));
        $this->assertSame(
            "FIELD(status, '1', '2', '3')",
            (string) $this->adapter->getFieldSql('status', [1, '', 2, 3])
        );
    }

    public function testCastExpressions(): void
    {
        $this->assertSame('value', (string) $this->adapter->castToText('value'));
        $this->assertSame('CAST(value AS DECIMAL(20,6))', (string) $this->adapter->castToNumeric('value'));
    }

    public function testCreateTableLike(): void
    {
        $this->adapter->expects($this->once())
            ->method('query')
            ->with('CREATE TABLE `new` LIKE `old`')
            ->willReturn('ok');
        $this->assertSame('ok', $this->adapter->createTableLike('new', 'old'));
    }

    public function testCreateTemporaryTableFromSelect(): void
    {
        $select = $this->createMock(Select::class);
        $select->method('__toString')->willReturn('SELECT 1');
        $select->method('getBind')->willReturn(['x' => 1]);
        $this->adapter->expects($this->once())
            ->method('query')
            ->with(
                'CREATE TEMPORARY TABLE `tmp` (PRIMARY KEY(id)) ENGINE=`memory` IGNORE (SELECT 1)',
                ['x' => 1]
            )
            ->willReturn('ok');
        $this->assertSame(
            'ok',
            $this->adapter->createTemporaryTableFromSelect('tmp', ['PRIMARY KEY(id)'], $select, 'memory')
        );
    }

    public function testCreateTemporaryTableFromSelectWithoutIndexes(): void
    {
        $select = $this->createMock(Select::class);
        $select->method('__toString')->willReturn('SELECT 1');
        $select->method('getBind')->willReturn([]);
        $this->adapter->expects($this->once())
            ->method('query')
            ->with('CREATE TEMPORARY TABLE `tmp`  ENGINE=`innodb` IGNORE (SELECT 1)', [])
            ->willReturn('ok');
        $this->adapter->createTemporaryTableFromSelect('tmp', [], $select);
    }
}
