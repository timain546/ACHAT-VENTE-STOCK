<?php

namespace App\Services\Achat;

use App\Libraries\MatchPolicy;
use DomainException;

class MatchingService extends BaseAchatService
{
    /**
     * Recalcule le rapprochement 3 pièces et conserve le résultat ligne par ligne.
     *
     * @return array{ok: bool, results: list<array>, block_reason: string}
     */
    public function match(int $invoiceId, bool $persist = true): array
    {
        $invoice = $this->db->table('supplier_invoice')->where('id', $invoiceId)->get()->getRowArray();
        if (! $invoice) {
            throw new DomainException('Facture introuvable.');
        }

        $lines = $this->db->table('supplier_invoice_line sil')
            ->select('sil.*, pol.received_accepted_qty, pol.returned_qty, pol.invoiced_qty,
                      pol.unit_price AS po_unit_price, pol.tax_rate AS po_tax_rate,
                      pol.quantity_ordered, prd.label AS product_label')
            ->join('purchase_order_line pol', 'pol.id = sil.purchase_order_line_id')
            ->join('product prd', 'prd.id = pol.product_id')
            ->where('sil.supplier_invoice_id', $invoiceId)
            ->orderBy('sil.id')
            ->get()
            ->getResultArray();

        if ($lines === []) {
            throw new DomainException('Facture sans ligne.');
        }

        $priceTolerance = $this->settingDecimal('PRICE_TOLERANCE_PCT', '0');
        $qtyTolerance   = $this->settingDecimal('QTY_TOLERANCE_PCT', '0');

        if ($persist) {
            $this->db->table('invoice_match_result')->where('supplier_invoice_id', $invoiceId)->delete();
        }

        $results   = [];
        $messages  = [];
        $allOk     = true;

        foreach ($lines as $line) {
            $evaluation = MatchPolicy::evaluateLine(
                $line['received_accepted_qty'],
                $line['returned_qty'],
                $line['invoiced_qty'],
                $line['quantity'],
                $line['po_unit_price'],
                $line['unit_price'],
                $line['po_tax_rate'],
                $line['tax_rate'],
                $priceTolerance,
                $qtyTolerance
            );

            $result = [
                'supplier_invoice_id'      => $invoiceId,
                'supplier_invoice_line_id' => (int) $line['id'],
                'purchase_order_line_id'   => (int) $line['purchase_order_line_id'],
                'accepted_qty'             => $this->numericQty($line['received_accepted_qty']),
                'returned_qty'             => $this->numericQty($line['returned_qty']),
                'already_invoiced_qty'     => $this->numericQty($line['invoiced_qty']),
                'billable_qty'             => $evaluation['billable_qty'],
                'invoice_qty'              => $this->numericQty($line['quantity']),
                'expected_price'           => $this->numeric($line['po_unit_price']),
                'invoice_price'            => $this->numeric($line['unit_price']),
                'expected_tax_rate'        => $this->numeric($line['po_tax_rate']),
                'invoice_tax_rate'         => $this->numeric($line['tax_rate']),
                'qty_status'               => $evaluation['qty_status'],
                'price_status'             => $evaluation['price_status'],
                'tax_status'               => $evaluation['tax_status'],
                'overall_status'           => $evaluation['overall_status'],
                'message'                  => $evaluation['message'],
                'created_at'               => $this->now(),
            ];

            if ($persist) {
                $this->db->table('invoice_match_result')->insert($result);
            }

            if ($evaluation['overall_status'] !== 'OK') {
                $allOk      = false;
                $messages[] = 'Ligne « ' . $line['product_label'] . ' » : ' . $evaluation['message'];
            }

            $results[] = $result;
        }

        $blockReason = implode("\n", $messages);

        if ($persist && in_array($invoice['validation_status'], ['BROUILLON', 'BLOQUEE'], true)) {
            $status = $allOk ? 'BROUILLON' : 'BLOQUEE';
            $this->db->table('supplier_invoice')->where('id', $invoiceId)->update([
                'validation_status' => $status,
                'block_reason'      => $allOk ? null : $blockReason,
            ]);
        }

        return [
            'ok'           => $allOk,
            'results'      => $results,
            'block_reason' => $blockReason,
        ];
    }

    public function results(int $invoiceId): array
    {
        return $this->db->table('invoice_match_result r')
            ->select('r.*, prd.label AS product_label')
            ->join('purchase_order_line pol', 'pol.id = r.purchase_order_line_id')
            ->join('product prd', 'prd.id = pol.product_id')
            ->where('r.supplier_invoice_id', $invoiceId)
            ->orderBy('r.id')
            ->get()
            ->getResultArray();
    }
}
