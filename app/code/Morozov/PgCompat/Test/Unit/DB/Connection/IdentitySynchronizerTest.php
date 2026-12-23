<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Connection;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Morozov\PgCompat\DB\Connection\IdentitySynchronizer;
use PHPUnit\Framework\TestCase;

class IdentitySynchronizerTest extends TestCase
{
    private IdentitySynchronizer $sync;

    protected function setUp(): void
    {
        $this->sync = new IdentitySynchronizer();
    }

    public function testSyncAfterInsertIgnoresNonInsert(): void
    {
        $pdo = $this->createMock(\PDO::class);
        $pdo->expects($this->never())->method('exec');
        $adapter = $this->createMock(AdapterInterface::class);
        $this->sync->syncAfterInsert($pdo, $adapter, 'UPDATE "t" SET a = 1');
    }

    public function testSyncAfterInsertBumpsIdentitySequence(): void
    {
        $pdo = $this->createMock(\PDO::class);
        $pdo->expects($this->once())->method('exec')->with($this->stringContains('setval'));
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('describeTable')->willReturn([
            'entity_id' => ['IDENTITY' => true],
            'sku' => ['IDENTITY' => false],
        ]);
        $adapter->method('quote')->willReturnCallback(static fn ($v) => "'" . $v . "'");
        $adapter->method('quoteIdentifier')->willReturnCallback(static fn ($v) => '"' . $v . '"');
        $this->sync->syncAfterInsert(
            $pdo,
            $adapter,
            'INSERT INTO "catalog_product_entity" (entity_id, sku) VALUES (1, \'x\')'
        );
    }

    public function testResolveLastInsertIdFromSequence(): void
    {
        $stmtSeq = $this->createMock(\PDOStatement::class);
        $stmtSeq->method('fetchColumn')->willReturn('catalog_product_entity_entity_id_seq');
        $stmtVal = $this->createMock(\PDOStatement::class);
        $stmtVal->method('fetchColumn')->willReturn('9');
        $pdo = $this->createMock(\PDO::class);
        $pdo->method('query')->willReturnOnConsecutiveCalls($stmtSeq, $stmtVal);
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('quote')->willReturnCallback(static fn ($v) => "'" . $v . "'");

        $this->assertSame('9', $this->sync->resolveLastInsertId($pdo, $adapter, '"t"', 'entity_id'));
    }

    public function testResolveLastInsertIdFallsBackToLastvalThenZero(): void
    {
        $pdo = $this->createMock(\PDO::class);
        $pdo->method('query')->willThrowException(new \RuntimeException('no seq'));
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('describeTable')->willReturn(['entity_id' => ['IDENTITY' => true]]);
        $adapter->method('quote')->willReturnCallback(static fn ($v) => "'" . $v . "'");
        $this->assertSame('0', $this->sync->resolveLastInsertId($pdo, $adapter, 't', null));
    }
}
