<?php

use App\Libraries\TotalsCalculator;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires sans base de données : HT / TVA / TTC et reliquat.
 *
 * @internal
 */
final class TotalsCalculatorTest extends TestCase
{
    public function testScenarioInvoiceTotals(): void
    {
        $totals = TotalsCalculator::fromLines([
            ['quantity' => '55', 'unit_price' => '10000.00', 'tax_rate' => '20'],
        ]);

        $this->assertSame('550000.00', $totals['subtotal_ht']);
        $this->assertSame('110000.00', $totals['tax_total']);
        $this->assertSame('660000.00', $totals['total_ttc']);
        $this->assertSame('550000.00', $totals['lines'][0]['line_total_ht']);
        $this->assertSame('110000.00', $totals['lines'][0]['tax_amount']);
    }

    public function testMultipleLinesAndRates(): void
    {
        $totals = TotalsCalculator::fromLines([
            ['quantity' => '100', 'unit_price' => '10000.00', 'tax_rate' => '20'],
            ['quantity' => '2.5', 'unit_price' => '1000.00', 'tax_rate' => '0'],
        ]);

        $this->assertSame('1002500.00', $totals['subtotal_ht']);
        $this->assertSame('200000.00', $totals['tax_total']);
        $this->assertSame('1202500.00', $totals['total_ttc']);
    }

    public function testRoundingOfTaxIsHalfUp(): void
    {
        $totals = TotalsCalculator::fromLines([
            ['quantity' => '1', 'unit_price' => '0.05', 'tax_rate' => '20'],
        ]);

        $this->assertSame('0.05', $totals['subtotal_ht']);
        $this->assertSame('0.01', $totals['tax_total']);
        $this->assertSame('0.06', $totals['total_ttc']);
    }

    public function testReliquatAfterPartialReception(): void
    {
        $this->assertSame('45.000', TotalsCalculator::reliquat('100', '55'));
        $this->assertSame('0.000', TotalsCalculator::reliquat('100', '100'));
        $this->assertSame('0.000', TotalsCalculator::reliquat('100', '105'));
        $this->assertSame('45.000', TotalsCalculator::reliquat('100.000', '55.000', '0.000'));
    }
}
