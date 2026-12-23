<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Connection;

use Morozov\PgCompat\DB\Connection\BindCoercer;
use PHPUnit\Framework\TestCase;

class BindCoercerTest extends TestCase
{
    private BindCoercer $coercer;

    protected function setUp(): void
    {
        $this->coercer = new BindCoercer();
    }

    public function testBooleansBecomeZeroAndOne(): void
    {
        $bind = $this->coercer->coerce([], ['a' => false, 'b' => true]);
        $this->assertSame(['a' => 0, 'b' => 1], $bind);
    }

    public function testFloatIntoIntegerColumnIsRounded(): void
    {
        $describe = ['qty' => ['DATA_TYPE' => 'int']];
        $bind = $this->coercer->coerce($describe, ['qty' => 2.6]);
        $this->assertSame(3, $bind['qty']);
    }

    public function testNumericStringWithDotIntoIntegerColumn(): void
    {
        $describe = ['qty' => ['DATA_TYPE' => 'BIGINT']];
        $bind = $this->coercer->coerce($describe, ['qty' => '4.2']);
        $this->assertSame(4, $bind['qty']);
    }

    public function testEmptyStringOnNumericColumnBecomesZero(): void
    {
        $describe = ['price' => ['DATA_TYPE' => 'decimal']];
        $bind = $this->coercer->coerce($describe, ['price' => '']);
        $this->assertSame(0, $bind['price']);
    }

    public function testEmptyStringOnTimestampColumnBecomesDatetime(): void
    {
        $describe = ['updated_at' => ['DATA_TYPE' => 'varchar']];
        $bind = $this->coercer->coerce($describe, ['updated_at' => '']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} /', $bind['updated_at']);
    }

    public function testEmptyStringOnDatetimeType(): void
    {
        $describe = ['ts' => ['DATA_TYPE' => 'timestamp']];
        $bind = $this->coercer->coerce($describe, ['ts' => '']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} /', $bind['ts']);
    }

    public function testNonEmptyNonNumericIsUnchanged(): void
    {
        $describe = ['sku' => ['DATA_TYPE' => 'varchar']];
        $bind = $this->coercer->coerce($describe, ['sku' => 'ABC']);
        $this->assertSame('ABC', $bind['sku']);
    }

    public function testOmitNullIdentity(): void
    {
        $describe = [
            'id' => ['IDENTITY' => true],
            'sku' => ['IDENTITY' => false],
        ];
        $bind = $this->coercer->omitNullIdentity($describe, ['id' => null, 'sku' => 'x', 'other' => '']);
        $this->assertArrayNotHasKey('id', $bind);
        $this->assertSame('x', $bind['sku']);
        $this->assertSame('', $bind['other']);
    }

    public function testOmitEmptyStringIdentity(): void
    {
        $describe = ['id' => ['IDENTITY' => 1]];
        $bind = $this->coercer->omitNullIdentity($describe, ['id' => '']);
        $this->assertSame([], $bind);
    }
}
