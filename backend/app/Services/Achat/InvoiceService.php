<?php

namespace App\Services\Achat;

use App\Libraries\Decimal;
use App\Libraries\TotalsCalculator;
use DomainException;

class InvoiceService extends BaseAchatService
{
    public function list(array $filters = []): array
    {
        $builder = $this->db->table('supplier_invoice i')
            ->select('i.*, s.name AS supplier_name, po.reference AS order_reference,
                      u.full_name AS creator_name')
            ->join('supplier s', 's.id = i.supplier_id')
            ->join('purchase_order po', 'po.id = i.purchase_order_id')
            ->join('app_user u', 'u.id = i.created_by')
            ->orderBy('i.created_at', 'DESC');

        if (! empty($filters['validation_status'])) {
            $builder->where('i.validation_status', $filters['validation_status']);
        }
        if (! empty($filters['payment_status'])) {
            $builder->where('i.payment_status', $filters['payment_status']);
        }
        if (! empty($filters['supplier_id'])) {
            $builder->where('i.supplier_id', (int) $filters['supplier_id']);
        }

        $invoices = $builder->get()->getResultArray();
        foreach ($invoices as &$invoice) {
            $invoice['remaining_due'] = $this->remainingDue((int) $invoice['id']);
        }
        unset($invoice);

        return $invoices;
    }

    public function find(int $id): ?array
    {
        $invoice = $this->db->table('supplier_invoice i')
            ->select('i.*, s.name AS supplier_name, s.code AS supplier_code,
                      po.reference AS order_reference, po.reception_status, po.status AS order_status,
                      u.full_name AS creator_name, v.full_name AS validator_name,
                      e.full_name AS exception_approver_name')
            ->join('supplier s', 's.id = i.supplier_id')
            ->join('purchase_order po', 'po.id = i.purchase_order_id')
            ->join('app_user u', 'u.id = i.created_by')
            ->join('app_user v', 'v.id = i.validated_by', 'left')
            ->join('app_user e', 'e.id = i.exception_approved_by', 'left')
            ->where('i.id', $id)
            ->get()
            ->getRowArray();

        if (! $invoice) {
            return null;
        }

        $invoice['lines'] = $this->db->table('supplier_invoice_line sil')
            ->select('sil.*, pol.unit_price AS po_unit_price, pol.tax_rate AS po_tax_rate,
                      pol.quantity_ordered, pol.received_accepted_qty, pol.returned_qty,
                      pol.invoiced_qty, prd.label AS product_label, prd.code AS product_code, prd.unit')
            ->join('purchase_order_line pol', 'pol.id = sil.purchase_order_line_id')
            ->join('product prd', 'prd.id = pol.product_id')
            ->where('sil.supplier_invoice_id', $id)
            ->orderBy('sil.id')
            ->get()
            ->getResultArray();

        $invoice['match_results'] = (new MatchingService($this->db))->results($id);

        $invoice['allocations'] = $this->db->table('payment_allocation pa')
            ->select('pa.*, p.reference AS payment_reference, p.payment_date, p.method')
            ->join('payment p', 'p.id = pa.payment_id')
            ->where('pa.invoice_id', $id)
            ->orderBy('p.payment_date')
            ->get()
            ->getResultArray();

        $invoice['credit_notes'] = $this->db->table('supplier_credit_note cn')
            ->where('cn.invoice_id', $id)
            ->orderBy('cn.created_at', 'DESC')
            ->get()
            ->getResultArray();

        $invoice['remaining_due'] = $this->remainingDue($id);

        return $invoice;
    }

    public function create(array $data, array $lines, int $userId): array
    {
        $this->assertNotEmpty($data['supplier_invoice_number'] ?? null, 'Le numéro de facture fournisseur est obligatoire.');
        $this->assertNotEmpty($data['invoice_date'] ?? null, 'La date de facture est obligatoire.');
        $this->assertNotEmpty($data['purchase_order_id'] ?? null, 'Le bon de commande est obligatoire.');
        $this->assertNotEmpty($data['supplier_id'] ?? null, 'Le fournisseur est obligatoire.');

        $order = $this->db->table('purchase_order')->where('id', (int) $data['purchase_order_id'])->get()->getRowArray();
        if (! $order) {
            throw new DomainException('Bon de commande introuvable.');
        }
        if (! in_array($order['status'], ['APPROUVE', 'CLOTURE'], true)) {
            throw new DomainException('La facture doit se rattacher à un BC approuvé ou clôturé.');
        }
        if ((int) $order['supplier_id'] !== (int) $data['supplier_id']) {
            throw new DomainException('Le fournisseur de la facture ne correspond pas au BC.');
        }

        $normalized = $this->normalizeNumber((string) $data['supplier_invoice_number']);
        $duplicate  = $this->db->table('supplier_invoice')
            ->where('supplier_id', (int) $data['supplier_id'])
            ->where('normalized_invoice_number', $normalized)
            ->whereNotIn('validation_status', ['ANNULEE', 'REJETEE'])
            ->countAllResults();
        if ($duplicate > 0) {
            throw new DomainException('Ce numéro de facture existe déjà pour ce fournisseur.');
        }

        $prepared = $this->prepareLines((int) $data['purchase_order_id'], $lines);
        $totals   = TotalsCalculator::fromLines($prepared);

        $invoiceId = $this->runInTransaction(function () use ($data, $prepared, $totals, $normalized, $userId): int {
            $year      = (int) date('Y');
            $reference = $this->nextNumber('FAC', $year);

            $this->db->table('supplier_invoice')->insert([
                'reference'                 => $reference,
                'supplier_id'               => (int) $data['supplier_id'],
                'purchase_order_id'         => (int) $data['purchase_order_id'],
                'supplier_invoice_number'   => trim((string) $data['supplier_invoice_number']),
                'normalized_invoice_number' => $normalized,
                'invoice_date'              => $data['invoice_date'],
                'due_date'                  => ! empty($data['due_date']) ? $data['due_date'] : null,
                'currency'                  => 'MGA',
                'subtotal_ht'               => $totals['subtotal_ht'],
                'tax_total'                 => $totals['tax_total'],
                'total_ttc'                 => $totals['total_ttc'],
                'validation_status'         => 'BROUILLON',
                'payment_status'            => 'A_PAYER',
                'created_by'                => $userId,
            ]);
            $id = (int) $this->db->insertID();

            foreach ($prepared as $index => $line) {
                $this->db->table('supplier_invoice_line')->insert([
                    'supplier_invoice_id'    => $id,
                    'purchase_order_line_id' => $line['purchase_order_line_id'],
                    'description'            => $line['description'],
                    'quantity'               => $line['quantity'],
                    'unit_price'             => $line['unit_price'],
                    'tax_rate'               => $line['tax_rate'],
                    'line_total_ht'          => $totals['lines'][$index]['line_total_ht'],
                ]);
            }

            $this->audit->log('SAISIE_FACTURE', 'supplier_invoice', $id, null, [
                'reference'               => $reference,
                'supplier_invoice_number' => trim((string) $data['supplier_invoice_number']),
                'total_ttc'               => $totals['total_ttc'],
                'purchase_order_id'       => (int) $data['purchase_order_id'],
            ], $userId);

            return $id;
        });

        $match = (new MatchingService($this->db))->match($invoiceId);

        return ['id' => $invoiceId, 'match' => $match];
    }

    public function update(int $invoiceId, array $data, array $lines, int $userId): array
    {
        $match = null;

        $this->runInTransaction(function () use ($invoiceId, $data, $lines, $userId, &$match): void {
            $invoice = $this->lockRow('supplier_invoice', $invoiceId);
            if (! in_array($invoice['validation_status'], ['BROUILLON', 'BLOQUEE'], true)) {
                throw new DomainException('Seule une facture brouillon ou bloquée peut être modifiée.');
            }

            $normalized = $this->normalizeNumber((string) $data['supplier_invoice_number']);
            $duplicate  = $this->db->table('supplier_invoice')
                ->where('supplier_id', (int) $invoice['supplier_id'])
                ->where('normalized_invoice_number', $normalized)
                ->where('id !=', $invoiceId)
                ->whereNotIn('validation_status', ['ANNULEE', 'REJETEE'])
                ->countAllResults();
            if ($duplicate > 0) {
                throw new DomainException('Ce numéro de facture existe déjà pour ce fournisseur.');
            }

            $prepared = $this->prepareLines((int) $invoice['purchase_order_id'], $lines);
            $totals   = TotalsCalculator::fromLines($prepared);

            $this->db->table('supplier_invoice')->where('id', $invoiceId)->update([
                'supplier_invoice_number'   => trim((string) $data['supplier_invoice_number']),
                'normalized_invoice_number' => $normalized,
                'invoice_date'              => $data['invoice_date'],
                'due_date'                  => ! empty($data['due_date']) ? $data['due_date'] : null,
                'subtotal_ht'               => $totals['subtotal_ht'],
                'tax_total'                 => $totals['tax_total'],
                'total_ttc'                 => $totals['total_ttc'],
                'block_reason'              => null,
            ]);

            $this->db->table('supplier_invoice_line')->where('supplier_invoice_id', $invoiceId)->delete();
            foreach ($prepared as $index => $line) {
                $this->db->table('supplier_invoice_line')->insert([
                    'supplier_invoice_id'    => $invoiceId,
                    'purchase_order_line_id' => $line['purchase_order_line_id'],
                    'description'            => $line['description'],
                    'quantity'               => $line['quantity'],
                    'unit_price'             => $line['unit_price'],
                    'tax_rate'               => $line['tax_rate'],
                    'line_total_ht'          => $totals['lines'][$index]['line_total_ht'],
                ]);
            }

            $this->audit->log('MODIFICATION_FACTURE', 'supplier_invoice', $invoiceId, null, [
                'total_ttc' => $totals['total_ttc'],
            ], $userId);
        });

        $match = (new MatchingService($this->db))->match($invoiceId);

        return ['id' => $invoiceId, 'match' => $match];
    }

    public function validate(int $invoiceId, int $userId): array
    {
        return $this->runInTransaction(function () use ($invoiceId, $userId): array {
            $invoice = $this->lockRow('supplier_invoice', $invoiceId);
            if ($invoice['validation_status'] !== 'BROUILLON') {
                throw new DomainException('Seule une facture au statut BROUILLON peut être validée. Utilisez l\'exception motivée si elle est bloquée.');
            }

            $this->lockInvoicePoLines($invoiceId);

            $match = (new MatchingService($this->db))->match($invoiceId);
            if (! $match['ok']) {
                $this->audit->log('FACTURE_BLOQUEE', 'supplier_invoice', $invoiceId, null, [
                    'motif' => $match['block_reason'],
                ], $userId);

                return ['ok' => false, 'message' => 'Facture bloquée par le rapprochement : ' . $match['block_reason']];
            }

            $this->db->table('supplier_invoice')->where('id', $invoiceId)->where('validation_status', 'BROUILLON')->update([
                'validation_status' => 'VALIDEE',
                'validated_by'      => $userId,
                'validated_at'      => $this->now(),
                'payment_status'    => 'A_PAYER',
                'block_reason'      => null,
            ]);
            if ($this->db->affectedRows() !== 1) {
                throw new DomainException('Validation concurrente détectée.');
            }

            $this->incrementInvoicedQuantities($invoiceId);

            $this->audit->log('VALIDATION_FACTURE', 'supplier_invoice', $invoiceId, ['validation_status' => 'BROUILLON'], [
                'validation_status' => 'VALIDEE',
                'payment_status'    => 'A_PAYER',
            ], $userId);

            return ['ok' => true, 'message' => 'Facture validée.'];
        });
    }

    public function authorizeException(int $invoiceId, int $userId, string $motif): void
    {
        $this->assertNotEmpty($motif, 'Le motif de l\'exception est obligatoire.');

        $this->runInTransaction(function () use ($invoiceId, $userId, $motif): void {
            $invoice = $this->lockRow('supplier_invoice', $invoiceId);
            if ($invoice['validation_status'] !== 'BLOQUEE') {
                throw new DomainException('Seule une facture bloquée peut faire l\'objet d\'une exception.');
            }
            if ((int) $invoice['created_by'] === $userId) {
                throw new DomainException('L\'exception doit être autorisée par une autre personne que le saisisseur.');
            }

            $user = $this->userWithRoles($userId);
            if (! $user || ! (in_array('FINANCE', $user['roles'], true) || in_array('ADMIN', $user['roles'], true))) {
                throw new DomainException('Seule la Finance peut autoriser une exception.');
            }

            $this->lockInvoicePoLines($invoiceId);

            $this->db->table('supplier_invoice')->where('id', $invoiceId)->where('validation_status', 'BLOQUEE')->update([
                'validation_status'     => 'VALIDEE',
                'exception_reason'      => trim($motif),
                'exception_approved_by' => $userId,
                'exception_approved_at' => $this->now(),
                'validated_by'          => $userId,
                'validated_at'          => $this->now(),
                'payment_status'        => 'A_PAYER',
            ]);
            if ($this->db->affectedRows() !== 1) {
                throw new DomainException('Validation concurrente détectée.');
            }

            $this->incrementInvoicedQuantities($invoiceId);

            $this->audit->log('EXCEPTION_FACTURE', 'supplier_invoice', $invoiceId, ['validation_status' => 'BLOQUEE'], [
                'validation_status' => 'VALIDEE',
                'motif'             => $motif,
            ], $userId);
        });
    }

    public function reject(int $invoiceId, int $userId, string $motif): void
    {
        $this->assertNotEmpty($motif, 'Le motif de rejet est obligatoire.');

        $this->runInTransaction(function () use ($invoiceId, $userId, $motif): void {
            $invoice = $this->lockRow('supplier_invoice', $invoiceId);
            if (! in_array($invoice['validation_status'], ['BROUILLON', 'BLOQUEE'], true)) {
                throw new DomainException('Cette facture ne peut plus être rejetée.');
            }

            $this->db->table('supplier_invoice')->where('id', $invoiceId)->update([
                'validation_status' => 'REJETEE',
                'rejection_reason'  => trim($motif),
            ]);

            $this->audit->log('REJET_FACTURE', 'supplier_invoice', $invoiceId, [
                'validation_status' => $invoice['validation_status'],
            ], ['validation_status' => 'REJETEE', 'motif' => $motif], $userId);
        });
    }

    public function cancel(int $invoiceId, int $userId, string $motif): void
    {
        $this->assertNotEmpty($motif, 'Le motif d\'annulation est obligatoire.');

        $this->runInTransaction(function () use ($invoiceId, $userId, $motif): void {
            $invoice = $this->lockRow('supplier_invoice', $invoiceId);
            if ($invoice['validation_status'] !== 'VALIDEE') {
                throw new DomainException('Seule une facture validée peut être annulée.');
            }
            $allocations = $this->db->table('payment_allocation')->where('invoice_id', $invoiceId)->countAllResults();
            if ($allocations > 0) {
                throw new DomainException('Impossible d\'annuler une facture ayant des paiements affectés.');
            }
            $credits = $this->db->table('supplier_credit_note')
                ->where('invoice_id', $invoiceId)
                ->where('status', 'IMPUTEE')
                ->countAllResults();
            if ($credits > 0) {
                throw new DomainException('Impossible d\'annuler une facture ayant des avoirs imputés.');
            }

            $this->db->query(
                'UPDATE purchase_order_line pol
                 SET invoiced_qty = GREATEST(0, pol.invoiced_qty - sil.quantity)
                 FROM supplier_invoice_line sil
                 WHERE sil.supplier_invoice_id = ? AND sil.purchase_order_line_id = pol.id',
                [$invoiceId]
            );

            $this->db->table('supplier_invoice')->where('id', $invoiceId)->update([
                'validation_status' => 'ANNULEE',
                'cancelled_at'      => $this->now(),
            ]);

            $this->audit->log('ANNULATION_FACTURE', 'supplier_invoice', $invoiceId, ['validation_status' => 'VALIDEE'], [
                'validation_status' => 'ANNULEE',
                'motif'             => $motif,
            ], $userId);
        });
    }

    public function createCreditNote(array $data, int $userId): int
    {
        $this->assertNotEmpty($data['reason'] ?? null, 'Le motif de l\'avoir est obligatoire.');
        $this->assertNotEmpty($data['supplier_id'] ?? null, 'Le fournisseur est obligatoire.');

        $amountHt = $data['amount_ht'] ?? '0';
        $taxRate  = $data['tax_rate'] ?? '20';
        $this->assertPositive($amountHt, 'Le montant HT de l\'avoir doit être positif.');
        $tax      = TotalsCalculator::taxAmount($amountHt, $taxRate);

        return $this->runInTransaction(function () use ($data, $userId, $amountHt, $tax): int {
            $reference = $this->nextNumber('AV', (int) date('Y'));

            $this->db->table('supplier_credit_note')->insert([
                'reference'         => $reference,
                'supplier_id'       => (int) $data['supplier_id'],
                'invoice_id'        => ! empty($data['invoice_id']) ? (int) $data['invoice_id'] : null,
                'purchase_order_id' => ! empty($data['purchase_order_id']) ? (int) $data['purchase_order_id'] : null,
                'amount_ht'         => $this->numeric($amountHt),
                'tax_amount'        => $tax,
                'total_ttc'         => Decimal::add($amountHt, $tax, Decimal::AMOUNT_SCALE),
                'reason'            => trim((string) $data['reason']),
                'status'            => 'BROUILLON',
                'created_by'        => $userId,
            ]);
            $id = (int) $this->db->insertID();

            $this->audit->log('CREATION_AVOIR', 'supplier_credit_note', $id, null, [
                'reference' => $reference,
                'amount_ht' => $amountHt,
                'tax'       => $tax,
            ], $userId);

            return $id;
        });
    }

    public function validateCreditNote(int $creditId, int $userId): void
    {
        $this->runInTransaction(function () use ($creditId, $userId): void {
            $credit = $this->lockRow('supplier_credit_note', $creditId);
            if ($credit['status'] !== 'BROUILLON') {
                throw new DomainException('Cet avoir n\'est pas en brouillon.');
            }

            $this->db->table('supplier_credit_note')->where('id', $creditId)->update([
                'status'       => 'VALIDEE',
                'validated_by' => $userId,
                'validated_at' => $this->now(),
            ]);

            $this->audit->log('VALIDATION_AVOIR', 'supplier_credit_note', $creditId, ['status' => 'BROUILLON'], ['status' => 'VALIDEE'], $userId);
        });
    }

    public function imputeCreditNote(int $creditId, int $userId): array
    {
        return $this->runInTransaction(function () use ($creditId, $userId): array {
            $credit = $this->lockRow('supplier_credit_note', $creditId);
            if ($credit['status'] !== 'VALIDEE') {
                throw new DomainException('Seul un avoir validé peut être imputé.');
            }
            if (empty($credit['invoice_id'])) {
                throw new DomainException('Aucune facture associée à cet avoir.');
            }

            $invoice = $this->db->table('supplier_invoice')->where('id', (int) $credit['invoice_id'])->get()->getRowArray();
            if (! $invoice) {
                throw new DomainException('Facture introuvable.');
            }
            if ($invoice['payment_status'] === 'SOLDEE') {
                return ['ok' => false, 'message' => 'La facture est déjà soldée : l\'avoir reste non imputé.'];
            }

            $this->db->table('supplier_credit_note')->where('id', $creditId)->update([
                'status'     => 'IMPUTEE',
                'imputed_at' => $this->now(),
            ]);
            $this->recomputePaymentStatus((int) $credit['invoice_id']);

            $this->audit->log('IMPUTATION_AVOIR', 'supplier_credit_note', $creditId, ['status' => 'VALIDEE'], [
                'status'    => 'IMPUTEE',
                'invoice_id' => (int) $credit['invoice_id'],
            ], $userId);

            return ['ok' => true, 'message' => 'Avoir imputé.'];
        });
    }

    public function remainingDue(int $invoiceId): string
    {
        $invoice = $this->db->table('supplier_invoice')->where('id', $invoiceId)->get()->getRowArray();
        if (! $invoice) {
            return '0.00';
        }

        $paidRow = $this->db->table('payment_allocation')->selectSum('amount', 'total')->where('invoice_id', $invoiceId)->get()->getRowArray();
        $paid    = $paidRow['total'] ?? '0.00';

        $creditRow = $this->db->table('supplier_credit_note')
            ->selectSum('total_ttc', 'total')
            ->where('invoice_id', $invoiceId)
            ->where('status', 'IMPUTEE')
            ->get()
            ->getRowArray();
        $credits = $creditRow['total'] ?? '0.00';

        $due = Decimal::sub((string) $invoice['total_ttc'], $paid, Decimal::AMOUNT_SCALE);
        $due = Decimal::sub($due, $credits, Decimal::AMOUNT_SCALE);

        return Decimal::isNegative($due, Decimal::AMOUNT_SCALE) ? '0.00' : $due;
    }

    public function recomputePaymentStatus(int $invoiceId): void
    {
        $invoice = $this->db->table('supplier_invoice')->where('id', $invoiceId)->get()->getRowArray();
        if (! $invoice || $invoice['validation_status'] !== 'VALIDEE') {
            return;
        }

        $paidRow = $this->db->table('payment_allocation')->selectSum('amount', 'total')->where('invoice_id', $invoiceId)->get()->getRowArray();
        $paid    = $paidRow['total'] ?? '0.00';

        $creditRow = $this->db->table('supplier_credit_note')
            ->selectSum('total_ttc', 'total')
            ->where('invoice_id', $invoiceId)
            ->where('status', 'IMPUTEE')
            ->get()
            ->getRowArray();
        $credits = $creditRow['total'] ?? '0.00';

        $settled   = Decimal::add($paid, $credits, Decimal::AMOUNT_SCALE);
        $remaining = Decimal::sub((string) $invoice['total_ttc'], $settled, Decimal::AMOUNT_SCALE);

        if (Decimal::compare($remaining, '0', Decimal::AMOUNT_SCALE) <= 0) {
            $status = 'SOLDEE';
        } elseif (Decimal::compare($settled, '0', Decimal::AMOUNT_SCALE) > 0) {
            $status = 'PARTIELLEMENT_PAYEE';
        } else {
            $status = 'A_PAYER';
        }

        $this->db->table('supplier_invoice')->where('id', $invoiceId)->update(['payment_status' => $status]);
    }

    public function payableInvoices(int $supplierId): array
    {
        $invoices = $this->db->table('supplier_invoice')
            ->where('supplier_id', $supplierId)
            ->where('validation_status', 'VALIDEE')
            ->whereIn('payment_status', ['A_PAYER', 'PARTIELLEMENT_PAYEE'])
            ->orderBy('invoice_date')
            ->get()
            ->getResultArray();

        foreach ($invoices as &$invoice) {
            $invoice['remaining_due'] = $this->remainingDue((int) $invoice['id']);
        }
        unset($invoice);

        return $invoices;
    }

    public function credits(array $filters = []): array
    {
        $builder = $this->db->table('supplier_credit_note cn')
            ->select('cn.*, s.name AS supplier_name, i.reference AS invoice_reference')
            ->join('supplier s', 's.id = cn.supplier_id')
            ->join('supplier_invoice i', 'i.id = cn.invoice_id', 'left')
            ->orderBy('cn.created_at', 'DESC');

        if (! empty($filters['status'])) {
            $builder->where('cn.status', $filters['status']);
        }

        return $builder->get()->getResultArray();
    }

    protected function prepareLines(int $poId, array $input): array
    {
        $poLines = [];
        foreach ($this->db->table('purchase_order_line')->where('purchase_order_id', $poId)->get()->getResultArray() as $line) {
            $poLines[(int) $line['id']] = $line;
        }

        $prepared = [];
        foreach ($input as $line) {
            $poLineId = (int) ($line['purchase_order_line_id'] ?? 0);
            if ($poLineId === 0 || ! isset($poLines[$poLineId])) {
                continue;
            }
            $quantity = $line['quantity'] ?? '0';
            $price    = $line['unit_price'] ?? $poLines[$poLineId]['unit_price'];
            $taxRate  = $line['tax_rate'] ?? $poLines[$poLineId]['tax_rate'];

            if (Decimal::compare($quantity, '0', Decimal::QTY_SCALE) <= 0) {
                continue;
            }
            $this->assertNotNegative($price, 'Prix unitaire invalide.');
            $this->assertNotNegative($taxRate, 'Taux de TVA invalide.');

            $prepared[] = [
                'purchase_order_line_id' => $poLineId,
                'description'            => $line['description'] ?? $poLines[$poLineId]['description'],
                'quantity'               => $this->numericQty($quantity),
                'unit_price'             => $this->numeric($price),
                'tax_rate'               => $this->numeric($taxRate),
            ];
        }

        if ($prepared === []) {
            throw new DomainException('La facture doit contenir au moins une ligne facturable.');
        }

        return $prepared;
    }

    protected function lockInvoicePoLines(int $invoiceId): void
    {
        $lineIds = array_column(
            $this->db->table('supplier_invoice_line')->select('purchase_order_line_id')->where('supplier_invoice_id', $invoiceId)->get()->getResultArray(),
            'purchase_order_line_id'
        );
        if ($lineIds === []) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($lineIds), '?'));
        $this->db->query(
            'SELECT id FROM purchase_order_line WHERE id IN (' . $placeholders . ') ORDER BY id FOR UPDATE',
            array_map('intval', $lineIds)
        );
    }

    protected function incrementInvoicedQuantities(int $invoiceId): void
    {
        $this->db->query(
            'UPDATE purchase_order_line pol
             SET invoiced_qty = pol.invoiced_qty + sil.quantity
             FROM supplier_invoice_line sil
             WHERE sil.supplier_invoice_id = ? AND sil.purchase_order_line_id = pol.id',
            [$invoiceId]
        );
    }

    protected function normalizeNumber(string $value): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($value)) ?? '');
    }
}
