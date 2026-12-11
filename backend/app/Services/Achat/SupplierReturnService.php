<?php

namespace App\Services\Achat;

use App\Libraries\Decimal;
use App\Libraries\TotalsCalculator;
use DomainException;

class SupplierReturnService extends BaseAchatService
{
    public function list(array $filters = []): array
    {
        $builder = $this->db->table('supplier_return sr')
            ->select('sr.*, po.reference AS order_reference, s.name AS supplier_name, u.full_name AS creator_name')
            ->join('purchase_order po', 'po.id = sr.purchase_order_id')
            ->join('supplier s', 's.id = sr.supplier_id')
            ->join('app_user u', 'u.id = sr.created_by')
            ->orderBy('sr.created_at', 'DESC');

        if (! empty($filters['status'])) {
            $builder->where('sr.status', $filters['status']);
        }
        if (! empty($filters['purchase_order_id'])) {
            $builder->where('sr.purchase_order_id', (int) $filters['purchase_order_id']);
        }

        return $builder->get()->getResultArray();
    }

    public function find(int $id): ?array
    {
        $return = $this->db->table('supplier_return sr')
            ->select('sr.*, po.reference AS order_reference, po.supplier_id, s.name AS supplier_name,
                      u.full_name AS creator_name, v.full_name AS validator_name')
            ->join('purchase_order po', 'po.id = sr.purchase_order_id')
            ->join('supplier s', 's.id = sr.supplier_id')
            ->join('app_user u', 'u.id = sr.created_by')
            ->join('app_user v', 'v.id = sr.validated_by', 'left')
            ->where('sr.id', $id)
            ->get()
            ->getRowArray();

        if (! $return) {
            return null;
        }

        $return['lines'] = $this->db->table('supplier_return_line srl')
            ->select('srl.*, pol.unit_price, pol.tax_rate, pol.received_accepted_qty, pol.returned_qty,
                      prd.label AS product_label, prd.code AS product_code, prd.unit')
            ->join('purchase_order_line pol', 'pol.id = srl.purchase_order_line_id')
            ->join('product prd', 'prd.id = pol.product_id')
            ->where('srl.supplier_return_id', $id)
            ->orderBy('srl.id')
            ->get()
            ->getResultArray();

        return $return;
    }

    public function createDraft(int $poId, array $lines, string $reason, ?int $receiptId, int $userId): int
    {
        $this->assertNotEmpty($reason, 'Le motif du retour fournisseur est obligatoire.');

        return $this->runInTransaction(function () use ($poId, $lines, $reason, $receiptId, $userId): int {
            $order = $this->lockRow('purchase_order', $poId);
            if (! in_array($order['status'], ['APPROUVE', 'CLOTURE'], true)) {
                throw new DomainException('Un retour fournisseur se fait sur un BC approuvé ou clôturé.');
            }

            $poLines = [];
            foreach ($this->db->table('purchase_order_line')->where('purchase_order_id', $poId)->get()->getResultArray() as $line) {
                $poLines[(int) $line['id']] = $line;
            }

            $prepared = [];
            foreach ($lines as $poLineId => $input) {
                $poLineId = (int) $poLineId;
                $qty      = $input['quantity'] ?? '0';
                if (Decimal::compare($qty, '0', Decimal::QTY_SCALE) <= 0) {
                    continue;
                }
                if (! isset($poLines[$poLineId])) {
                    throw new DomainException('Ligne de commande invalide.');
                }

                $poLine = $poLines[$poLineId];
                $available = Decimal::sub($poLine['received_accepted_qty'], $poLine['returned_qty'], Decimal::QTY_SCALE);
                if (Decimal::compare($qty, $available, Decimal::QTY_SCALE) > 0) {
                    throw new DomainException('La quantité retournée dépasse la quantité acceptée non encore retournée.');
                }

                $prepared[] = [
                    'purchase_order_line_id' => $poLineId,
                    'quantity'               => $this->numericQty($qty),
                ];
            }

            if ($prepared === []) {
                throw new DomainException('Aucune quantité à retourner.');
            }

            $year      = (int) date('Y');
            $reference = $this->nextNumber('RF', $year);

            $this->db->table('supplier_return')->insert([
                'reference'         => $reference,
                'purchase_order_id' => $poId,
                'receipt_id'        => $receiptId,
                'supplier_id'       => (int) $order['supplier_id'],
                'reason'            => trim($reason),
                'status'            => 'BROUILLON',
                'created_by'        => $userId,
            ]);
            $returnId = (int) $this->db->insertID();

            foreach ($prepared as $line) {
                $line['supplier_return_id'] = $returnId;
                $this->db->table('supplier_return_line')->insert($line);
            }

            $this->audit->log('CREATION_RETOUR', 'supplier_return', $returnId, null, [
                'reference'         => $reference,
                'purchase_order_id' => $poId,
                'motif'             => $reason,
                'lignes'            => count($prepared),
            ], $userId);

            return $returnId;
        });
    }

    public function validate(int $returnId, int $userId): void
    {
        $this->runInTransaction(function () use ($returnId, $userId): void {
            $return = $this->lockRow('supplier_return', $returnId);
            if ($return['status'] !== 'BROUILLON') {
                throw new DomainException('Ce retour est déjà validé : aucun nouveau mouvement ne sera créé.');
            }

            $poId = (int) $return['purchase_order_id'];
            $this->lockRow('purchase_order', $poId);
            $this->db->query('SELECT id FROM purchase_order_line WHERE purchase_order_id = ? ORDER BY id FOR UPDATE', [$poId]);

            $lines = $this->db->table('supplier_return_line')->where('supplier_return_id', $returnId)->orderBy('id')->get()->getResultArray();
            if ($lines === []) {
                throw new DomainException('Retour sans ligne.');
            }

            $this->db->table('supplier_return')->where('id', $returnId)->where('status', 'BROUILLON')->update([
                'status'       => 'VALIDEE',
                'validated_by' => $userId,
                'validated_at' => $this->now(),
            ]);
            if ($this->db->affectedRows() !== 1) {
                throw new DomainException('Validation concurrente détectée : aucun mouvement créé.');
            }

            $creditLines = [];
            $creditTotalHt = '0.00';
            $creditTotalTax = '0.00';

            foreach ($lines as $line) {
                $poLine = $this->db->table('purchase_order_line')->where('id', (int) $line['purchase_order_line_id'])->get()->getRowArray();
                if (! $poLine) {
                    throw new DomainException('Ligne de commande introuvable.');
                }

                $this->db->table('stock_movement')->insert([
                    'product_id'             => (int) $poLine['product_id'],
                    'movement_type'          => 'RETOUR_FOURNISSEUR',
                    'quantity'               => $line['quantity'],
                    'source_type'            => 'SUPPLIER_RETURN',
                    'source_line_id'         => (int) $line['id'],
                    'purchase_order_line_id' => (int) $poLine['id'],
                    'created_by'             => $userId,
                ]);

                $this->db->query(
                    'UPDATE purchase_order_line SET returned_qty = returned_qty + ? WHERE id = ?',
                    [$line['quantity'], $poLine['id']]
                );

                if (Decimal::compare($poLine['invoiced_qty'], '0', Decimal::QTY_SCALE) > 0) {
                    $creditQty = Decimal::min($line['quantity'], $poLine['invoiced_qty'], Decimal::QTY_SCALE);
                    $lineHt    = TotalsCalculator::lineTotalHt($creditQty, $poLine['unit_price']);
                    $lineTax   = TotalsCalculator::taxAmount($lineHt, $poLine['tax_rate']);
                    $creditTotalHt  = Decimal::add($creditTotalHt, $lineHt, Decimal::AMOUNT_SCALE);
                    $creditTotalTax = Decimal::add($creditTotalTax, $lineTax, Decimal::AMOUNT_SCALE);
                    $creditLines[]  = [
                        'purchase_order_line_id' => (int) $poLine['id'],
                        'quantity'               => $creditQty,
                        'amount_ht'              => $lineHt,
                    ];
                }
            }

            if ($creditLines !== []) {
                $invoiceRow = $this->db->table('supplier_invoice_line sil')
                    ->select('si.id')
                    ->join('supplier_invoice si', 'si.id = sil.supplier_invoice_id')
                    ->whereIn('sil.purchase_order_line_id', array_column($creditLines, 'purchase_order_line_id'))
                    ->where('si.validation_status', 'VALIDEE')
                    ->orderBy('si.id', 'DESC')
                    ->get()
                    ->getRowArray();

                $reference = $this->nextNumber('AV', (int) date('Y'));
                $this->db->table('supplier_credit_note')->insert([
                    'reference'         => $reference,
                    'supplier_id'       => (int) $return['supplier_id'],
                    'invoice_id'        => $invoiceRow['id'] ?? null,
                    'purchase_order_id' => $poId,
                    'amount_ht'         => $creditTotalHt,
                    'tax_amount'        => $creditTotalTax,
                    'total_ttc'         => Decimal::add($creditTotalHt, $creditTotalTax, Decimal::AMOUNT_SCALE),
                    'reason'            => 'Retour fournisseur ' . $return['reference'],
                    'status'            => 'BROUILLON',
                    'created_by'        => $userId,
                ]);
                $creditId = (int) $this->db->insertID();
                $this->audit->log('CREATION_AVOIR_AUTO', 'supplier_credit_note', $creditId, null, [
                    'reference' => $reference,
                    'retour'    => $return['reference'],
                    'total_ttc' => Decimal::add($creditTotalHt, $creditTotalTax, Decimal::AMOUNT_SCALE),
                ], $userId);
            }

            $this->audit->log('VALIDATION_RETOUR', 'supplier_return', $returnId, ['status' => 'BROUILLON'], [
                'status' => 'VALIDEE',
                'lignes' => count($lines),
            ], $userId);
        });
    }

    public function returnableLines(int $poId): array
    {
        $lines = $this->db->table('purchase_order_line pol')
            ->select('pol.*, prd.label AS product_label, prd.code AS product_code, prd.unit')
            ->join('product prd', 'prd.id = pol.product_id')
            ->where('pol.purchase_order_id', $poId)
            ->orderBy('pol.id')
            ->get()
            ->getResultArray();

        foreach ($lines as &$line) {
            $available = Decimal::sub($line['received_accepted_qty'], $line['returned_qty'], Decimal::QTY_SCALE);
            $line['returnable'] = Decimal::isNegative($available, Decimal::QTY_SCALE) ? '0.000' : $available;
        }
        unset($line);

        return $lines;
    }
}
