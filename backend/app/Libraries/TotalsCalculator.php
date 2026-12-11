<?php

namespace App\Libraries;

/**
 * Calculs HT / TVA / TTC, sans base de données (testable en isolation).
 */
final class TotalsCalculator
{
    public static function lineTotalHt($quantity, $unitPrice): string
    {
        return Decimal::mul($quantity, Decimal::QTY_SCALE, $unitPrice, Decimal::AMOUNT_SCALE, Decimal::AMOUNT_SCALE);
    }

    public static function taxAmount($amountHt, $taxRate): string
    {
        return Decimal::pct($amountHt, $taxRate, Decimal::AMOUNT_SCALE, Decimal::AMOUNT_SCALE);
    }

    /**
     * @param list<array{quantity: mixed, unit_price: mixed, tax_rate: mixed}> $lines
     *
     * @return array{subtotal_ht: string, tax_total: string, total_ttc: string, lines: list<array{line_total_ht: string, tax_amount: string}>}
     */
    public static function fromLines(array $lines): array
    {
        $subtotal = '0.00';
        $taxTotal = '0.00';
        $computed = [];

        foreach ($lines as $line) {
            $lineHt = self::lineTotalHt($line['quantity'] ?? 0, $line['unit_price'] ?? 0);
            $tax    = self::taxAmount($lineHt, $line['tax_rate'] ?? 0);

            $subtotal = Decimal::add($subtotal, $lineHt, Decimal::AMOUNT_SCALE);
            $taxTotal = Decimal::add($taxTotal, $tax, Decimal::AMOUNT_SCALE);

            $computed[] = [
                'line_total_ht' => $lineHt,
                'tax_amount'    => $tax,
            ];
        }

        return [
            'subtotal_ht' => $subtotal,
            'tax_total'   => $taxTotal,
            'total_ttc'   => Decimal::add($subtotal, $taxTotal, Decimal::AMOUNT_SCALE),
            'lines'       => $computed,
        ];
    }

    public static function reliquat($ordered, $cumulAccepted, $cumulQuarantine = 0): string
    {
        $reliquat = Decimal::sub($ordered, $cumulAccepted, Decimal::QTY_SCALE);
        if (Decimal::isNegative($reliquat, Decimal::QTY_SCALE)) {
            return Decimal::str(0, Decimal::QTY_SCALE);
        }

        return $reliquat;
    }
}
