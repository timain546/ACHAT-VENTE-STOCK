<?php

use App\Libraries\MatchPolicy;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires sans base de données : rapprochement 3 pièces.
 *
 * @internal
 */
final class MatchPolicyTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (defined('APPPATH')) {
            require_once APPPATH . 'Helpers/achat_helper.php';
        }
    }

    public function testConformingLine(): void
    {
        $result = MatchPolicy::evaluateLine('60', '0', '0', '60', '10000', '10000', '20', '20');

        $this->assertSame('60.000', $result['billable_qty']);
        $this->assertSame('OK', $result['qty_status']);
        $this->assertSame('OK', $result['price_status']);
        $this->assertSame('OK', $result['tax_status']);
        $this->assertSame('OK', $result['overall_status']);
        $this->assertSame('Ligne conforme.', $result['message']);
    }

    public function testInvoiceQuantityAboveBillableIsRejected(): void
    {
        $result = MatchPolicy::evaluateLine('55', '0', '0', '60', '10000', '10000', '20', '20');

        $this->assertSame('55.000', $result['billable_qty']);
        $this->assertSame('ECHEC', $result['qty_status']);
        $this->assertSame('ECHEC', $result['overall_status']);
    }

    public function testReturnsReduceBillableQuantity(): void
    {
        $result = MatchPolicy::evaluateLine('55', '5', '0', '50', '10000', '10000', '20', '20');

        $this->assertSame('50.000', $result['billable_qty']);
        $this->assertSame('OK', $result['overall_status']);
    }

    public function testAlreadyInvoicedQuantityReducesBillableQuantity(): void
    {
        $result = MatchPolicy::evaluateLine('100', '0', '40', '60', '10000', '10000', '20', '20');

        $this->assertSame('60.000', $result['billable_qty']);
        $this->assertSame('OK', $result['overall_status']);
    }

    public function testBillableQuantityNeverNegative(): void
    {
        $result = MatchPolicy::evaluateLine('10', '2', '20', '0', '10000', '10000', '20', '20');

        $this->assertSame('0.000', $result['billable_qty']);
        $this->assertSame('OK', $result['qty_status']);
    }

    public function testPriceTolerance(): void
    {
        $strict = MatchPolicy::evaluateLine('10', '0', '0', '10', '10000', '10100', '20', '20', '0');
        $this->assertSame('ECHEC', $strict['price_status']);
        $this->assertSame('1.0000', $strict['price_gap_pct']);
        $this->assertSame('ECHEC', $strict['overall_status']);

        $tolerant = MatchPolicy::evaluateLine('10', '0', '0', '10', '10000', '10100', '20', '20', '1');
        $this->assertSame('OK', $tolerant['price_status']);
        $this->assertSame('OK', $tolerant['overall_status']);
    }

    public function testQuantityTolerance(): void
    {
        $result = MatchPolicy::evaluateLine('100', '0', '0', '101', '10000', '10000', '20', '20', '0', '1');

        $this->assertSame('101.000', $result['allowed_qty']);
        $this->assertSame('OK', $result['qty_status']);
    }

    public function testTaxRateMustMatch(): void
    {
        $result = MatchPolicy::evaluateLine('10', '0', '0', '10', '10000', '10000', '20', '0');

        $this->assertSame('ECHEC', $result['tax_status']);
        $this->assertSame('ECHEC', $result['overall_status']);
    }
}
