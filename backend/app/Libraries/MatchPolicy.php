<?php

namespace App\Libraries;

/**
 * Rapprochement à trois pièces (BC / réception acceptée / facture).
 * Logique pure, testable sans base de données.
 */
final class MatchPolicy
{
    /**
     * @return array{
     *   billable_qty: string,
     *   allowed_qty: string,
     *   qty_status: string,
     *   price_status: string,
     *   tax_status: string,
     *   overall_status: string,
     *   price_gap_pct: string,
     *   message: string
     * }
     */
    public static function evaluateLine(
        $acceptedQty,
        $returnedQty,
        $alreadyInvoicedQty,
        $invoiceQty,
        $expectedPrice,
        $invoicePrice,
        $expectedTaxRate,
        $invoiceTaxRate,
        $priceTolerancePct = 0,
        $qtyTolerancePct = 0
    ): array {
        $billable = Decimal::sub($acceptedQty, $returnedQty, Decimal::QTY_SCALE);
        $billable = Decimal::sub($billable, $alreadyInvoicedQty, Decimal::QTY_SCALE);
        if (Decimal::isNegative($billable, Decimal::QTY_SCALE)) {
            $billable = Decimal::str(0, Decimal::QTY_SCALE);
        }

        $qtyFactor  = Decimal::add('1.0000', Decimal::div($qtyTolerancePct, Decimal::PCT_SCALE, '100', 0, Decimal::PCT_SCALE), Decimal::PCT_SCALE);
        $allowedQty = Decimal::mul($billable, Decimal::QTY_SCALE, $qtyFactor, Decimal::PCT_SCALE, Decimal::QTY_SCALE);
        $qtyOk      = Decimal::compare($invoiceQty, $allowedQty, Decimal::QTY_SCALE) <= 0;

        if (Decimal::compare((string) $expectedPrice, '0', Decimal::AMOUNT_SCALE) === 0) {
            $priceGap = Decimal::compare((string) $invoicePrice, '0', Decimal::AMOUNT_SCALE) === 0 ? '0.0000' : '100.0000';
        } else {
            $priceGap = Decimal::pctChange($expectedPrice, $invoicePrice);
        }
        $absGap    = Decimal::abs($priceGap, Decimal::PCT_SCALE);
        $priceOk   = Decimal::compare($absGap, $priceTolerancePct, Decimal::PCT_SCALE) <= 0;
        $taxOk     = Decimal::compare($expectedTaxRate, $invoiceTaxRate, Decimal::AMOUNT_SCALE) === 0;

        $messages = [];
        if (! $qtyOk) {
            $messages[] = 'Quantité facturée ' . qty_fr($invoiceQty) . ' > facturable ' . qty_fr($billable)
                . ' (tolérance ' . pct_fr($qtyTolerancePct) . ').';
        }
        if (! $priceOk) {
            $messages[] = 'Écart de prix ' . pct_fr($priceGap) . ' hors tolérance ' . pct_fr($priceTolerancePct) . '.';
        }
        if (! $taxOk) {
            $messages[] = 'Taux de TVA facture ' . pct_fr($invoiceTaxRate) . ' différent du BC ' . pct_fr($expectedTaxRate) . '.';
        }

        $overall = ($qtyOk && $priceOk && $taxOk) ? 'OK' : 'ECHEC';

        return [
            'billable_qty'   => $billable,
            'allowed_qty'    => $allowedQty,
            'qty_status'     => $qtyOk ? 'OK' : 'ECHEC',
            'price_status'   => $priceOk ? 'OK' : 'ECHEC',
            'tax_status'     => $taxOk ? 'OK' : 'ECHEC',
            'overall_status' => $overall,
            'price_gap_pct'  => $priceGap,
            'message'        => $messages === [] ? 'Ligne conforme.' : implode(' ', $messages),
        ];
    }
}
