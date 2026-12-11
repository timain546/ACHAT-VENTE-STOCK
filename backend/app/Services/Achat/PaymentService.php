<?php

namespace App\Services\Achat;

use App\Libraries\Decimal;
use DomainException;

class PaymentService extends BaseAchatService
{
    public function list(array $filters = []): array
    {
        $builder = $this->db->table('payment p')
            ->select('p.*, s.name AS supplier_name, u.full_name AS creator_name,
                      (SELECT COALESCE(SUM(pa.amount), 0) FROM payment_allocation pa WHERE pa.payment_id = p.id) AS allocated_total')
            ->join('supplier s', 's.id = p.supplier_id')
            ->join('app_user u', 'u.id = p.created_by')
            ->orderBy('p.payment_date', 'DESC')
            ->orderBy('p.id', 'DESC');

        if (! empty($filters['supplier_id'])) {
            $builder->where('p.supplier_id', (int) $filters['supplier_id']);
        }

        return $builder->get()->getResultArray();
    }

    public function find(int $id): ?array
    {
        $payment = $this->db->table('payment p')
            ->select('p.*, s.name AS supplier_name, u.full_name AS creator_name')
            ->join('supplier s', 's.id = p.supplier_id')
            ->join('app_user u', 'u.id = p.created_by')
            ->where('p.id', $id)
            ->get()
            ->getRowArray();

        if (! $payment) {
            return null;
        }

        $payment['allocations'] = $this->db->table('payment_allocation pa')
            ->select('pa.*, i.reference AS invoice_reference, i.supplier_invoice_number,
                      i.total_ttc, i.payment_status')
            ->join('supplier_invoice i', 'i.id = pa.invoice_id')
            ->where('pa.payment_id', $id)
            ->orderBy('pa.id')
            ->get()
            ->getResultArray();

        return $payment;
    }

    public function create(array $data, array $allocations, int $userId): int
    {
        $this->assertNotEmpty($data['supplier_id'] ?? null, 'Le fournisseur est obligatoire.');
        $this->assertNotEmpty($data['payment_date'] ?? null, 'La date de paiement est obligatoire.');
        $this->assertNotEmpty($data['method'] ?? null, 'Le mode de paiement est obligatoire.');
        $this->assertPositive($data['amount'] ?? '0', 'Le montant du paiement doit être positif.');

        $supplierId = (int) $data['supplier_id'];
        $supplier   = $this->db->table('supplier')->where('id', $supplierId)->get()->getRowArray();
        if (! $supplier) {
            throw new DomainException('Fournisseur introuvable.');
        }

        $filtered = [];
        $allocatedTotal = '0.00';
        foreach ($allocations as $invoiceId => $amount) {
            $invoiceId = (int) $invoiceId;
            if ($invoiceId <= 0 || Decimal::compare($amount, '0', Decimal::AMOUNT_SCALE) <= 0) {
                continue;
            }
            $this->assertPositive($amount, 'Chaque affectation doit être positive.');
            $filtered[$invoiceId] = $this->numeric($amount);
            $allocatedTotal = Decimal::add($allocatedTotal, $amount, Decimal::AMOUNT_SCALE);
        }

        if ($filtered === []) {
            throw new DomainException('Affectez au moins une facture au paiement.');
        }
        if (Decimal::compare($allocatedTotal, $data['amount'], Decimal::AMOUNT_SCALE) > 0) {
            throw new DomainException('Le total affecté dépasse le montant du paiement.');
        }

        $invoiceService = new InvoiceService($this->db);
        foreach ($filtered as $invoiceId => $amount) {
            $invoice = $this->db->table('supplier_invoice')->where('id', $invoiceId)->get()->getRowArray();
            if (! $invoice) {
                throw new DomainException('Facture introuvable.');
            }
            if ($invoice['validation_status'] !== 'VALIDEE') {
                throw new DomainException('Seule une facture validée est payable.');
            }
            if ((int) $invoice['supplier_id'] !== $supplierId) {
                throw new DomainException('Toutes les factures affectées doivent appartenir au même fournisseur.');
            }
            $remaining = $invoiceService->remainingDue($invoiceId);
            if (Decimal::compare($amount, $remaining, Decimal::AMOUNT_SCALE) > 0) {
                throw new DomainException('Une affectation dépasse le reste dû de la facture ' . $invoice['reference'] . '.');
            }
        }

        return $this->runInTransaction(function () use ($data, $filtered, $supplierId, $userId): int {
            $placeholders = implode(',', array_fill(0, count($filtered), '?'));
            $this->db->query(
                'SELECT id FROM supplier_invoice WHERE id IN (' . $placeholders . ') ORDER BY id FOR UPDATE',
                array_keys($filtered)
            );

            $reference = $this->nextNumber('PAI', (int) date('Y'));

            $this->db->table('payment')->insert([
                'reference'    => $reference,
                'supplier_id'  => $supplierId,
                'payment_date' => $data['payment_date'],
                'amount'       => $this->numeric($data['amount']),
                'method'       => trim((string) $data['method']),
                'note'         => $data['note'] ?? null,
                'created_by'   => $userId,
            ]);
            $paymentId = (int) $this->db->insertID();

            $invoiceService = new InvoiceService($this->db);
            foreach ($filtered as $invoiceId => $amount) {
                $this->db->table('payment_allocation')->insert([
                    'payment_id' => $paymentId,
                    'invoice_id' => $invoiceId,
                    'amount'     => $amount,
                ]);
                $invoiceService->recomputePaymentStatus($invoiceId);
            }

            $this->audit->log('CREATION_PAIEMENT', 'payment', $paymentId, null, [
                'reference'    => $reference,
                'supplier_id'  => $supplierId,
                'amount'       => $data['amount'],
                'affectations' => $filtered,
            ], $userId);

            return $paymentId;
        });
    }
}
