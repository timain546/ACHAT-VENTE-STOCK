<?php

namespace App\Services\Achat;

use App\Libraries\Decimal;
use App\Libraries\TotalsCalculator;
use DomainException;

class ReceiptService extends BaseAchatService
{
    public function list(array $filters = []): array
    {
        $builder = $this->db->table('receipt r')
            ->select('r.*, po.reference AS order_reference, s.name AS supplier_name, u.full_name AS creator_name')
            ->join('purchase_order po', 'po.id = r.purchase_order_id')
            ->join('supplier s', 's.id = po.supplier_id')
            ->join('app_user u', 'u.id = r.created_by')
            ->orderBy('r.created_at', 'DESC');

        if (! empty($filters['status'])) {
            $builder->where('r.status', $filters['status']);
        }
        if (! empty($filters['purchase_order_id'])) {
            $builder->where('r.purchase_order_id', (int) $filters['purchase_order_id']);
        }

        return $builder->get()->getResultArray();
    }

    public function find(int $id): ?array
    {
        $receipt = $this->db->table('receipt r')
            ->select('r.*, po.reference AS order_reference, po.status AS order_status,
                      po.reception_status, s.name AS supplier_name, u.full_name AS creator_name,
                      v.full_name AS validator_name')
            ->join('purchase_order po', 'po.id = r.purchase_order_id')
            ->join('supplier s', 's.id = po.supplier_id')
            ->join('app_user u', 'u.id = r.created_by')
            ->join('app_user v', 'v.id = r.validated_by', 'left')
            ->where('r.id', $id)
            ->get()
            ->getRowArray();

        if (! $receipt) {
            return null;
        }

        $receipt['lines'] = $this->db->table('receipt_line rl')
            ->select('rl.*, pol.quantity_ordered, pol.unit_price, pol.tax_rate,
                      prd.label AS product_label, prd.code AS product_code, prd.unit')
            ->join('purchase_order_line pol', 'pol.id = rl.purchase_order_line_id')
            ->join('product prd', 'prd.id = pol.product_id')
            ->where('rl.receipt_id', $id)
            ->orderBy('rl.id')
            ->get()
            ->getResultArray();

        $receipt['returns'] = $this->db->table('supplier_return sr')
            ->where('sr.purchase_order_id', (int) $receipt['purchase_order_id'])
            ->orderBy('sr.created_at', 'DESC')
            ->get()
            ->getResultArray();

        return $receipt;
    }

    public function createDraft(int $poId, array $header, array $lines, int $userId): int
    {
        return $this->runInTransaction(function () use ($poId, $header, $lines, $userId): int {
            $order = $this->lockRow('purchase_order', $poId);
            if ($order['status'] !== 'APPROUVE') {
                throw new DomainException('Seul un BC approuvé peut être réceptionné.');
            }
            if ($order['reception_status'] === 'TOTAL') {
                throw new DomainException('Ce bon de commande est déjà entièrement réceptionné.');
            }

            $poLines = [];
            foreach ($this->db->table('purchase_order_line')->where('purchase_order_id', $poId)->get()->getResultArray() as $line) {
                $poLines[(int) $line['id']] = $line;
            }

            $quarantineEnabled = $this->settingBool('QUARANTINE_ENABLED', false);
            $prepared = [];

            foreach ($lines as $poLineId => $input) {
                $poLineId = (int) $poLineId;
                if (! isset($poLines[$poLineId])) {
                    throw new DomainException('Ligne de commande invalide.');
                }

                $received   = $input['quantity_received'] ?? '0';
                $accepted   = $input['quantity_accepted'] ?? '0';
                $refused    = $input['quantity_refused'] ?? '0';
                $quarantine = $input['quantity_quarantine'] ?? '0';

                if (Decimal::compare($received, '0', Decimal::QTY_SCALE) <= 0) {
                    continue;
                }

                $this->assertNotNegative($received, 'Quantité reçue invalide.', Decimal::QTY_SCALE);
                $this->assertNotNegative($accepted, 'Quantité acceptée invalide.', Decimal::QTY_SCALE);
                $this->assertNotNegative($refused, 'Quantité refusée invalide.', Decimal::QTY_SCALE);
                $this->assertNotNegative($quarantine, 'Quantité en quarantaine invalide.', Decimal::QTY_SCALE);

                $split = Decimal::add(Decimal::add($accepted, $refused, Decimal::QTY_SCALE), $quarantine, Decimal::QTY_SCALE);
                if (Decimal::compare($split, $received, Decimal::QTY_SCALE) !== 0) {
                    throw new DomainException('Pour chaque ligne : reçu = accepté + refusé + quarantaine.');
                }

                if (Decimal::compare($refused, '0', Decimal::QTY_SCALE) > 0 && trim((string) ($input['refusal_reason'] ?? '')) === '') {
                    throw new DomainException('Un motif est obligatoire pour toute quantité refusée.');
                }

                if (Decimal::compare($quarantine, '0', Decimal::QTY_SCALE) > 0) {
                    if (! $quarantineEnabled) {
                        throw new DomainException('La quarantaine est désactivée dans les paramètres.');
                    }
                    if (trim((string) ($input['quarantine_reason'] ?? '')) === '') {
                        throw new DomainException('Un motif est obligatoire pour toute quantité en quarantaine.');
                    }
                }

                $poLine = $poLines[$poLineId];
                $cumulAccepted = Decimal::add($poLine['received_accepted_qty'], $accepted, Decimal::QTY_SCALE);
                $cumulQuarantine = Decimal::add($poLine['quarantine_qty'], $quarantine, Decimal::QTY_SCALE);
                $cumul = Decimal::add($cumulAccepted, $cumulQuarantine, Decimal::QTY_SCALE);
                if (Decimal::compare($cumul, $poLine['quantity_ordered'], Decimal::QTY_SCALE) > 0) {
                    throw new DomainException('Le cumul reçu/accepté dépasse la quantité commandée.');
                }

                $prepared[] = [
                    'purchase_order_line_id' => $poLineId,
                    'quantity_received'      => $this->numericQty($received),
                    'quantity_accepted'      => $this->numericQty($accepted),
                    'quantity_refused'       => $this->numericQty($refused),
                    'quantity_quarantine'    => $this->numericQty($quarantine),
                    'refusal_reason'         => $input['refusal_reason'] ?? null,
                    'quarantine_reason'      => $input['quarantine_reason'] ?? null,
                ];
            }

            if ($prepared === []) {
                throw new DomainException('Aucune quantité reçue : impossible de créer la réception.');
            }

            $year      = (int) date('Y');
            $reference = $this->nextNumber('BR', $year);

            $this->db->table('receipt')->insert([
                'reference'          => $reference,
                'purchase_order_id'  => $poId,
                'supplier_bl_number' => $header['supplier_bl_number'] ?? null,
                'received_at'        => ! empty($header['received_at']) ? $header['received_at'] : $this->now(),
                'status'             => 'BROUILLON',
                'notes'              => $header['notes'] ?? null,
                'created_by'         => $userId,
            ]);
            $receiptId = (int) $this->db->insertID();

            foreach ($prepared as $line) {
                $line['receipt_id'] = $receiptId;
                $this->db->table('receipt_line')->insert($line);
            }

            $this->audit->log('CREATION_RECEPTION', 'receipt', $receiptId, null, [
                'reference'         => $reference,
                'purchase_order_id' => $poId,
                'lignes'            => count($prepared),
            ], $userId);

            return $receiptId;
        });
    }

    public function validate(int $receiptId, int $userId): void
    {
        $this->runInTransaction(function () use ($receiptId, $userId): void {
            $receipt = $this->lockRow('receipt', $receiptId);
            if ($receipt['status'] !== 'BROUILLON') {
                throw new DomainException('Cette réception est déjà validée : aucun nouveau mouvement ne sera créé.');
            }

            $poId  = (int) $receipt['purchase_order_id'];
            $order = $this->lockRow('purchase_order', $poId);
            if ($order['status'] !== 'APPROUVE') {
                throw new DomainException('Le bon de commande n\'est pas dans un état permettant la réception.');
            }

            // Verrou explicite des lignes de commande concernées.
            $this->db->query(
                'SELECT id FROM purchase_order_line WHERE purchase_order_id = ? ORDER BY id FOR UPDATE',
                [$poId]
            );

            $lines = $this->db->table('receipt_line')->where('receipt_id', $receiptId)->orderBy('id')->get()->getResultArray();
            if ($lines === []) {
                throw new DomainException('Réception sans ligne.');
            }

            $this->db->table('receipt')->where('id', $receiptId)->where('status', 'BROUILLON')->update([
                'status'       => 'VALIDEE',
                'validated_by' => $userId,
                'validated_at' => $this->now(),
            ]);
            if ($this->db->affectedRows() !== 1) {
                throw new DomainException('Validation concurrente détectée : aucun mouvement créé.');
            }

            foreach ($lines as $line) {
                if (Decimal::compare($line['quantity_accepted'], '0', Decimal::QTY_SCALE) > 0) {
                    $this->insertMovement(
                        (int) $line['purchase_order_line_id'],
                        'RECEPTION',
                        $line['quantity_accepted'],
                        'RECEIPT',
                        (int) $line['id'],
                        $userId
                    );
                }
                if (Decimal::compare($line['quantity_quarantine'], '0', Decimal::QTY_SCALE) > 0) {
                    $this->insertMovement(
                        (int) $line['purchase_order_line_id'],
                        'QUARANTAINE',
                        $line['quantity_quarantine'],
                        'RECEIPT',
                        (int) $line['id'],
                        $userId
                    );
                }

                $this->db->query(
                    'UPDATE purchase_order_line
                     SET received_accepted_qty = received_accepted_qty + ?, quarantine_qty = quarantine_qty + ?
                     WHERE id = ?',
                    [$line['quantity_accepted'], $line['quantity_quarantine'], $line['purchase_order_line_id']]
                );
            }

            $this->refreshReceptionStatus($poId, $userId);

            $this->audit->log('VALIDATION_RECEPTION', 'receipt', $receiptId, ['status' => 'BROUILLON'], [
                'status' => 'VALIDEE',
                'lignes' => count($lines),
            ], $userId);
        });
    }

    public function releaseQuarantine(int $receiptLineId, int $userId): void
    {
        $this->runInTransaction(function () use ($receiptLineId, $userId): void {
            $line = $this->db->table('receipt_line')->where('id', $receiptLineId)->get()->getRowArray();
            if (! $line) {
                throw new DomainException('Ligne de réception introuvable.');
            }
            $receipt = $this->db->table('receipt')->where('id', (int) $line['receipt_id'])->get()->getRowArray();
            if (! $receipt || $receipt['status'] !== 'VALIDEE') {
                throw new DomainException('Seule une réception validée peut libérer sa quarantaine.');
            }

            $qty = $line['quantity_quarantine'];
            if (Decimal::compare($qty, '0', Decimal::QTY_SCALE) <= 0) {
                throw new DomainException('Aucune quantité en quarantaine sur cette ligne.');
            }

            $poLine = $this->db->table('purchase_order_line')->where('id', (int) $line['purchase_order_line_id'])->get()->getRowArray();
            if (! $poLine || Decimal::compare($poLine['quarantine_qty'], $qty, Decimal::QTY_SCALE) < 0) {
                throw new DomainException('Quarantaine déjà libérée ou refusée.');
            }

            $this->insertMovement(
                (int) $line['purchase_order_line_id'],
                'QUARANTAINE_LIBERATION',
                $qty,
                'RECEIPT',
                $receiptLineId,
                $userId
            );

            $this->db->query(
                'UPDATE purchase_order_line
                 SET quarantine_qty = quarantine_qty - ?, received_accepted_qty = received_accepted_qty + ?
                 WHERE id = ?',
                [$qty, $qty, $line['purchase_order_line_id']]
            );

            $this->refreshReceptionStatus((int) $receipt['purchase_order_id'], $userId);

            $this->audit->log('LIBERATION_QUARANTAINE', 'receipt_line', $receiptLineId, null, [
                'quantite' => $qty,
            ], $userId);
        });
    }

    public function refuseQuarantine(int $receiptLineId, string $motif, int $userId): void
    {
        $this->assertNotEmpty($motif, 'Le motif de refus de quarantaine est obligatoire.');

        $this->runInTransaction(function () use ($receiptLineId, $motif, $userId): void {
            $line = $this->db->table('receipt_line')->where('id', $receiptLineId)->get()->getRowArray();
            if (! $line) {
                throw new DomainException('Ligne de réception introuvable.');
            }
            $qty = $line['quantity_quarantine'];
            if (Decimal::compare($qty, '0', Decimal::QTY_SCALE) <= 0) {
                throw new DomainException('Aucune quantité en quarantaine sur cette ligne.');
            }

            $this->db->query(
                'UPDATE purchase_order_line SET quarantine_qty = quarantine_qty - ? WHERE id = ?',
                [$qty, $line['purchase_order_line_id']]
            );

            $this->audit->log('REFUS_QUARANTAINE', 'receipt_line', $receiptLineId, null, [
                'quantite' => $qty,
                'motif'    => $motif,
            ], $userId);
        });
    }

    public function poLinesForReceipt(int $poId): array
    {
        $lines = $this->db->table('purchase_order_line pol')
            ->select('pol.*, prd.label AS product_label, prd.code AS product_code, prd.unit')
            ->join('product prd', 'prd.id = pol.product_id')
            ->where('pol.purchase_order_id', $poId)
            ->orderBy('pol.id')
            ->get()
            ->getResultArray();

        foreach ($lines as &$line) {
            $line['reliquat'] = TotalsCalculator::reliquat(
                $line['quantity_ordered'],
                Decimal::add($line['received_accepted_qty'], $line['quarantine_qty'], Decimal::QTY_SCALE)
            );
        }
        unset($line);

        return $lines;
    }

    protected function insertMovement(int $poLineId, string $type, $quantity, string $sourceType, int $sourceLineId, int $userId): void
    {
        $poLine = $this->db->table('purchase_order_line')->where('id', $poLineId)->get()->getRowArray();
        if (! $poLine) {
            throw new DomainException('Ligne de commande introuvable.');
        }

        $this->db->table('stock_movement')->insert([
            'product_id'            => (int) $poLine['product_id'],
            'movement_type'         => $type,
            'quantity'              => $this->numericQty($quantity),
            'source_type'           => $sourceType,
            'source_line_id'        => $sourceLineId,
            'purchase_order_line_id' => $poLineId,
            'created_by'            => $userId,
        ]);
    }

    protected function refreshReceptionStatus(int $poId, int $userId): void
    {
        $lines = $this->db->table('purchase_order_line')->where('purchase_order_id', $poId)->get()->getResultArray();
        $totalOrdered = '0.000';
        $totalAccepted = '0.000';
        $anyReceived = false;

        foreach ($lines as $line) {
            $totalOrdered  = Decimal::add($totalOrdered, $line['quantity_ordered'], Decimal::QTY_SCALE);
            $totalAccepted = Decimal::add($totalAccepted, $line['received_accepted_qty'], Decimal::QTY_SCALE);
            if (Decimal::compare($line['received_accepted_qty'], '0', Decimal::QTY_SCALE) > 0) {
                $anyReceived = true;
            }
        }

        if (Decimal::compare($totalAccepted, $totalOrdered, Decimal::QTY_SCALE) >= 0) {
            $status = 'TOTAL';
        } elseif ($anyReceived) {
            $status = 'PARTIEL';
        } else {
            $status = 'NON_RECU';
        }

        $update = ['reception_status' => $status];
        if ($status === 'TOTAL') {
            $update['status']    = 'CLOTURE';
            $update['closed_at'] = $this->now();
        }
        $this->db->table('purchase_order')->where('id', $poId)->update($update);

        $this->audit->log('MISE_A_JOUR_RECEPTION_BC', 'purchase_order', $poId, null, [
            'reception_status' => $status,
            'total_accepte'    => $totalAccepted,
            'total_commandé'   => $totalOrdered,
        ], $userId);
    }
}
