<?php

use App\Libraries\Decimal;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires sans base de données : arithmétique décimale exacte.
 *
 * @internal
 */
final class DecimalTest extends TestCase
{
    public function testScaledAndStrAreExact(): void
    {
        $this->assertSame(100000000, Decimal::scaled('1000000', Decimal::AMOUNT_SCALE));
        $this->assertSame('1000000.00', Decimal::str(100000000, Decimal::AMOUNT_SCALE));
        $this->assertSame('1000000', Decimal::str(100000000, Decimal::AMOUNT_SCALE, true));
        $this->assertSame('0.001', Decimal::str(1, Decimal::QTY_SCALE));
        $this->assertSame('20.0000', Decimal::str(200000, Decimal::PCT_SCALE));
    }

    public function testRoundingIsHalfUp(): void
    {
        $this->assertSame('1.24', Decimal::str(Decimal::scaled('1.235', 2), 2));
        $this->assertSame('1.23', Decimal::str(Decimal::scaled('1.234', 2), 2));
        $this->assertSame('-1.24', Decimal::str(Decimal::scaled('-1.235', 2), 2));
        $this->assertSame('0.01', Decimal::add('0.004', '0.004', 2));
    }

    public function testAddSubMulDiv(): void
    {
        $this->assertSame('1250000.00', Decimal::add('1000000.00', '250000.00', Decimal::AMOUNT_SCALE));
        $this->assertSame('750000.00', Decimal::sub('1000000.00', '250000.00', Decimal::AMOUNT_SCALE));
        $this->assertSame('1000000.00', Decimal::mul('100', Decimal::QTY_SCALE, '10000.00', Decimal::AMOUNT_SCALE, Decimal::AMOUNT_SCALE));
        $this->assertSame('12.50', Decimal::div('100', Decimal::AMOUNT_SCALE, '8', Decimal::AMOUNT_SCALE, Decimal::AMOUNT_SCALE));
        $this->assertSame('0.00', Decimal::div('1', Decimal::AMOUNT_SCALE, '0', Decimal::AMOUNT_SCALE, Decimal::AMOUNT_SCALE));
    }

    public function testPercentAndComparison(): void
    {
        $this->assertSame('200000.00', Decimal::pct('1000000.00', '20', Decimal::AMOUNT_SCALE, Decimal::AMOUNT_SCALE));
        $this->assertSame('110000.00', Decimal::pct('550000.00', '20', Decimal::AMOUNT_SCALE, Decimal::AMOUNT_SCALE));
        $this->assertSame(0, Decimal::compare('1000000', '1000000.00'));
        $this->assertSame(-1, Decimal::compare('999999.99', '1000000'));
        $this->assertSame(1, Decimal::compare('1000000.01', '1000000'));
        $this->assertTrue(Decimal::isZero('0.000', Decimal::QTY_SCALE));
        $this->assertTrue(Decimal::isNegative('-0.001', Decimal::QTY_SCALE));
    }

    public function testRescaleRounds(): void
    {
        $this->assertSame(1235, Decimal::rescale(123456, 5, 3));
        $this->assertSame(1240000, Decimal::rescale(1235000, 4, 2));
        $this->assertSame(1000, Decimal::rescale(1000, 3, 2));
    }
}
