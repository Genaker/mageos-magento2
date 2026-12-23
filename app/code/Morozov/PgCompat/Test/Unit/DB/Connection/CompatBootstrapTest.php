<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Connection;

use Morozov\PgCompat\DB\Connection\CompatBootstrap;
use PHPUnit\Framework\TestCase;

class CompatBootstrapTest extends TestCase
{
    public function testEnsureCreatesRoundAndCitextThenMarksReady(): void
    {
        $stmt = $this->createMock(\PDOStatement::class);
        $stmt->method('fetchColumn')->willReturn(false);
        $pdo = $this->createMock(\PDO::class);
        $pdo->expects($this->exactly(3))->method('exec');
        $pdo->method('query')->willReturn($stmt);

        $bootstrap = new CompatBootstrap();
        $called = false;
        $bootstrap->ensure($pdo, static function () use (&$called) {
            $called = true;
        });
        $this->assertTrue($bootstrap->isReady());
        $this->assertFalse($called);

        $bootstrap->ensure($pdo, static function () use (&$called) {
            $called = true;
        });
        $this->assertFalse($called);
    }

    public function testEnsureAltersSkuWhenNotCitext(): void
    {
        $stmt = $this->createMock(\PDOStatement::class);
        $stmt->method('fetchColumn')->willReturn('1');
        $pdo = $this->createMock(\PDO::class);
        $pdo->method('query')->willReturn($stmt);
        $pdo->expects($this->exactly(4))->method('exec');

        $bootstrap = new CompatBootstrap();
        $called = false;
        $bootstrap->ensure($pdo, static function () use (&$called) {
            $called = true;
        });
        $this->assertTrue($called);
        $this->assertTrue($bootstrap->isReady());
    }

    public function testEnsureFailureLeavesNotReady(): void
    {
        $pdo = $this->createMock(\PDO::class);
        $pdo->method('exec')->willThrowException(new \RuntimeException('fail'));
        $bootstrap = new CompatBootstrap();
        $bootstrap->markDirty();
        $bootstrap->ensure($pdo, static fn () => null);
        $this->assertFalse($bootstrap->isReady());
    }
}
