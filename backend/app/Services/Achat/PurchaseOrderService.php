<?php

namespace App\Services\Achat;

use App\Libraries\Decimal;
use App\Libraries\TotalsCalculator;
use DomainException;

class PurchaseOrderService extends BaseAchatService
{
    public function list(array $filters = []): array
    {
        $builder = $this->db->table('purchase_order po')
            ->select('po.*, s.name AS supplier_name, pr.reference AS request_reference,
                      u.full_name AS creator_name')
            ->join('supplier s', 's.id = po.supplier_id')
            ->join('purchase_request pr', 'pr.id = po.purchase_request_id')
            ->join('app_user u', 'u.id = po.created_by')
            ->orderBy('po.created_at', 'DESC');

        if (! empty($filters['status'])) {
            $builder->where('po.status', $filters['status']);
        }
        if (! empty($filters['reception_status'])) {
            $builder->where('po.reception_status', $filters['reception_status']);
        }
        if (! empty($filters['supplier_id'])) {
            $builder->where('po.supplier_id', (int) $filters['supplier_id']);
        }

        return $builder->get()->getResultArray();
    }

    public function find(int $id): ?array
    {
        $order = $this->db->table('purchase_order po')
            ->select('po.*, s.name AS supplier_name, s.code AS supplier_code,
                      pr.reference AS request_reference, pr.need_description AS request_need,
                      u.full_name AS creator_name, pf.reference AS proforma_reference')
            ->join('supplier s', 's.id = po.supplier_id')
            ->join('purchase_request pr', 'pr.id = po.purchase_request_id')
            ->join('app_user u', 'u.id = po.created_by')
            ->join('proforma pf', 'pf.id = po.selected_proforma_id', 'left')
            ->where('po.id', $id)
            ->get()
            ->getRowArray();

        if (! $order) {
            return null;
        }

        $order['lines'] = $this->db->table('purchase_order_line pol')
            ->select('pol.*, prd.code AS product_code, prd.label AS product_label, prd.unit,
                      prl.quantity AS request_quantity, prl.estimated_unit_price')
            ->join('product prd', 'prd.id = pol.product_id')
            ->join('purchase_request_line prl', 'prl.id = pol.purchase_request_line_id')
            ->where('pol.purchase_order_id', $id)
            ->orderBy('pol.id')
            ->get()
            ->getResultArray();

        foreach ($order['lines'] as &$line) {
            $line['reliquat'] = TotalsCalculator::reliquat($line['quantity_ordered'], $line['received_accepted_qty']);
        }
        unset($line);

        $order['receipts'] = $this->db->table('receipt r')
            ->select('r.*, u.full_name AS creator_name')
            ->join('app_user u', 'u.id = r.created_by')
            ->where('r.purchase_order_id', $id)
            ->orderBy('r.created_at', 'DESC')
            ->get()
            ->getResultArray();

        $order['versions'] = $this->db->table('purchase_order_version v')
            ->select('v.id, v.version, v.reason, v.created_at, u.full_name AS author_name')
            ->join('app_user u', 'u.id = v.author_id')
            ->where('v.purchase_order_id', $id)
            ->orderBy('v.version', 'DESC')
            ->get()
            ->getResultArray();

        $order['approvals'] = $this->db->table('approval_step a')
            ->select('a.*, u.full_name AS approver_name')
            ->join('app_user u', 'u.id = a.approver_id')
            ->where('a.document_type', 'BC')
            ->where('a.document_id', $id)
            ->orderBy('a.document_version')
            ->orderBy('a.decided_at')
            ->get()
            ->getResultArray();

        $order['invoices'] = $this->db->table('supplier_invoice i')
            ->select('i.*')
            ->where('i.purchase_order_id', $id)
            ->orderBy('i.created_at', 'DESC')
            ->get()
            ->getResultArray();

        return $order;
    }

    public function createFromRequest(int $requestId, array $data, int $userId): int
    {
        $prService = new PurchaseRequestService($this->db);
        $request   = $prService->find($requestId);
        if (! $request) {
            throw new DomainException('Demande introuvable.');
        }
        if ($request['status'] !== 'APPROUVE') {
            throw new DomainException('Seule une demande approuvée peut être transformée en bon de commande.');
        }
        if (empty($request['selected_proforma_id'])) {
            throw new DomainException('Aucune pro-forma retenue pour cette demande.');
        }

        $proformaLines = [];
        foreach ($request['proformas'] as $proforma) {
            if ((int) $proforma['id'] === (int) $request['selected_proforma_id']) {
                foreach ($proforma['lines'] as $line) {
                    $proformaLines[(int) $line['purchase_request_line_id']] = $line;
                }
            }
        }
        if ($proformaLines === []) {
            throw new DomainException('La pro-forma retenue ne contient aucune ligne.');
        }

        $overrides = $data['lines'] ?? [];
        $lines     = [];
        foreach ($request['lines'] as $requestLine) {
            $prLineId = (int) $requestLine['id'];
            if (! isset($proformaLines[$prLineId])) {
                continue;
            }

            $ordered  = $this->orderedQtyForRequestLine($prLineId);
            $remaining = Decimal::sub($requestLine['quantity'], $ordered, Decimal::QTY_SCALE);
            if (Decimal::isNegative($remaining, Decimal::QTY_SCALE)) {
                $remaining = '0.000';
            }

            $wanted = $overrides[$prLineId]['quantity'] ?? $remaining;
            if (Decimal::compare($wanted, '0', Decimal::QTY_SCALE) <= 0) {
                continue;
            }
            if (Decimal::compare($wanted, $remaining, Decimal::QTY_SCALE) > 0) {
                throw new DomainException('La quantité commandée dépasse le reliquat de la ligne « ' . $requestLine['product_label'] . ' ».');
            }

            $proformaLine = $proformaLines[$prLineId];
            $lineTotal    = TotalsCalculator::lineTotalHt($wanted, $proformaLine['unit_price']);

            $lines[] = [
                'purchase_request_line_id' => $prLineId,
                'product_id'               => (int) $requestLine['product_id'],
                'description'              => $requestLine['description'] ?: $requestLine['product_label'],
                'quantity_ordered'         => $this->numericQty($wanted),
                'unit_price'               => $this->numeric($proformaLine['unit_price']),
                'tax_rate'                 => $this->numeric($proformaLine['tax_rate']),
                'line_total_ht'            => $lineTotal,
            ];
        }

        if ($lines === []) {
            throw new DomainException('Toutes les lignes de la demande sont déjà commandées.');
        }

        $totals = TotalsCalculator::fromLines(array_map(static fn (array $line): array => [
            'quantity'   => $line['quantity_ordered'],
            'unit_price' => $line['unit_price'],
            'tax_rate'   => $line['tax_rate'],
        ], $lines));

        return $this->runInTransaction(function () use ($requestId, $request, $lines, $totals, $userId, $data): int {
            $year      = (int) date('Y');
            $reference = $this->nextNumber('BC', $year);

            $this->db->table('purchase_order')->insert([
                'reference'             => $reference,
                'purchase_request_id'   => $requestId,
                'supplier_id'           => $this->supplierIdForProforma((int) $request['selected_proforma_id']),
                'selected_proforma_id'  => (int) $request['selected_proforma_id'],
                'status'                => 'BROUILLON',
                'reception_status'      => 'NON_RECU',
                'version'               => 1,
                'currency'              => 'MGA',
                'subtotal_ht'           => $totals['subtotal_ht'],
                'tax_total'             => $totals['tax_total'],
                'total_ttc'             => $totals['total_ttc'],
                'delivery_days'         => ! empty($data['delivery_days']) ? (int) $data['delivery_days'] : null,
                'conditions'            => $data['conditions'] ?? null,
                'created_by'            => $userId,
            ]);
            $poId = (int) $this->db->insertID();

            foreach ($lines as $index => $line) {
                $line['purchase_order_id'] = $poId;
                $this->db->table('purchase_order_line')->insert($line);
            }

            $this->audit->log('CREATION_BC', 'purchase_order', $poId, null, [
                'reference'       => $reference,
                'purchase_request_id' => $requestId,
                'status'          => 'BROUILLON',
                'total_ttc'       => $totals['total_ttc'],
            ], $userId);

            return $poId;
        });
    }

    public function updateDraft(int $poId, array $data, int $userId): void
    {
        $this->runInTransaction(function () use ($poId, $data, $userId): void {
            $order = $this->lockRow('purchase_order', $poId);
            if ($order['status'] !== 'BROUILLON') {
                throw new DomainException('Seul un bon de commande en brouillon peut être modifié.');
            }

            $lines = $this->db->table('purchase_order_line')->where('purchase_order_id', $poId)->get()->getResultArray();
            $input = $data['lines'] ?? [];

            foreach ($lines as $line) {
                $changes = $input[$line['id']] ?? [];
                $quantity = $changes['quantity_ordered'] ?? $line['quantity_ordered'];
                $price    = $changes['unit_price'] ?? $line['unit_price'];
                $taxRate  = $changes['tax_rate'] ?? $line['tax_rate'];

                $this->assertPositive($quantity, 'Quantité commandée invalide.', Decimal::QTY_SCALE);
                $this->assertNotNegative($price, 'Prix unitaire invalide.');

                $orderedOther = $this->orderedQtyForRequestLine((int) $line['purchase_request_line_id'], $poId);
                $prLine       = $this->db->table('purchase_request_line')->where('id', (int) $line['purchase_request_line_id'])->get()->getRowArray();
                $max          = Decimal::sub($prLine['quantity'], $orderedOther, Decimal::QTY_SCALE);
                if (Decimal::compare($quantity, $max, Decimal::QTY_SCALE) > 0) {
                    throw new DomainException('La quantité commandée dépasse le reliquat de la demande.');
                }

                $lineTotal = TotalsCalculator::lineTotalHt($quantity, $price);
                $this->db->table('purchase_order_line')->where('id', $line['id'])->update([
                    'quantity_ordered' => $this->numericQty($quantity),
                    'unit_price'       => $this->numeric($price),
                    'tax_rate'         => $this->numeric($taxRate),
                    'line_total_ht'    => $lineTotal,
                ]);
            }

            $this->db->table('purchase_order')->where('id', $poId)->update([
                'delivery_days' => ! empty($data['delivery_days']) ? (int) $data['delivery_days'] : null,
                'conditions'    => $data['conditions'] ?? null,
            ]);
            $this->recomputeTotals($poId);

            $this->audit->log('MODIFICATION_BC', 'purchase_order', $poId, null, [
                'delivery_days' => $data['delivery_days'] ?? null,
                'conditions'    => $data['conditions'] ?? null,
            ], $userId);
        });
    }

    public function submit(int $poId, int $userId): void
    {
        $this->runInTransaction(function () use ($poId, $userId): void {
            $order = $this->lockRow('purchase_order', $poId);
            if ($order['status'] !== 'BROUILLON') {
                throw new DomainException('Seul un bon de commande en brouillon peut être soumis.');
            }
            $count = $this->db->table('purchase_order_line')->where('purchase_order_id', $poId)->countAllResults();
            if ($count < 1) {
                throw new DomainException('Impossible de soumettre un bon de commande sans ligne.');
            }

            $this->db->table('purchase_order')->where('id', $poId)->update([
                'status'           => 'SOUMIS',
                'submitted_at'     => $this->now(),
                'rejection_reason' => null,
            ]);

            $this->audit->log('SOUMISSION_BC', 'purchase_order', $poId, ['status' => 'BROUILLON'], ['status' => 'SOUMIS'], $userId);
        });
    }

    public function amend(int $poId, array $data, string $reason, int $userId): array
    {
        $this->assertNotEmpty($reason, 'Le motif de l\'avenant est obligatoire.');

        return $this->runInTransaction(function () use ($poId, $data, $reason, $userId): array {
            $order = $this->lockRow('purchase_order', $poId);
            if ($order['status'] !== 'APPROUVE') {
                throw new DomainException('Un avenant ne peut être créé que sur un BC approuvé.');
            }

            if (! empty($data['supplier_id']) && (int) $data['supplier_id'] !== (int) $order['supplier_id']) {
                throw new DomainException('Un changement de fournisseur impose un nouveau bon de commande.');
            }

            $currentLines = $this->db->table('purchase_order_line')->where('purchase_order_id', $poId)->orderBy('id')->get()->getResultArray();
            $snapshot = $this->snapshot($order, $currentLines);

            $this->db->table('purchase_order_version')->insert([
                'purchase_order_id' => $poId,
                'version'           => (int) $order['version'],
                'snapshot'          => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
                'reason'            => trim($reason),
                'author_id'         => $userId,
            ]);

            $input = $data['lines'] ?? [];
            $increased = false;

            foreach ($currentLines as $line) {
                $changes  = $input[$line['id']] ?? [];
                $quantity = $changes['quantity_ordered'] ?? $line['quantity_ordered'];
                $price    = $changes['unit_price'] ?? $line['unit_price'];
                $taxRate  = $changes['tax_rate'] ?? $line['tax_rate'];

                $this->assertPositive($quantity, 'Quantité d\'avenant invalide.', Decimal::QTY_SCALE);
                $this->assertNotNegative($price, 'Prix d\'avenant invalide.');

                $minQty = Decimal::add($line['received_accepted_qty'], $line['quarantine_qty'], Decimal::QTY_SCALE);
                if (Decimal::compare($quantity, $minQty, Decimal::QTY_SCALE) < 0) {
                    throw new DomainException('Un avenant ne peut pas descendre sous la quantité déjà acceptée/reçue.');
                }

                $orderedOther = $this->orderedQtyForRequestLine((int) $line['purchase_request_line_id'], $poId);
                $prLine       = $this->db->table('purchase_request_line')->where('id', (int) $line['purchase_request_line_id'])->get()->getRowArray();
                $max          = Decimal::sub($prLine['quantity'], $orderedOther, Decimal::QTY_SCALE);
                if (Decimal::compare($quantity, $max, Decimal::QTY_SCALE) > 0) {
                    throw new DomainException('La quantité de l\'avenant dépasse le reliquat de la demande.');
                }

                if (Decimal::compare($quantity, $line['quantity_ordered'], Decimal::QTY_SCALE) > 0
                    || Decimal::compare($price, $line['unit_price'], Decimal::AMOUNT_SCALE) > 0) {
                    $increased = true;
                }

                $lineTotal = TotalsCalculator::lineTotalHt($quantity, $price);
                $this->db->table('purchase_order_line')->where('id', $line['id'])->update([
                    'quantity_ordered' => $this->numericQty($quantity),
                    'unit_price'       => $this->numeric($price),
                    'tax_rate'         => $this->numeric($taxRate),
                    'line_total_ht'    => $lineTotal,
                ]);
            }

            $totals = $this->recomputeTotals($poId);
            if (Decimal::compare($totals['total_ttc'], $order['total_ttc'], Decimal::AMOUNT_SCALE) > 0) {
                $increased = true;
            }

            $newVersion = (int) $order['version'] + 1;
            $this->db->table('purchase_order')->where('id', $poId)->update([
                'version'         => $newVersion,
                'status'          => $increased ? 'SOUMIS' : 'APPROUVE',
                'submitted_at'    => $increased ? $this->now() : $order['submitted_at'],
                'approved_at'     => $increased ? null : $order['approved_at'],
                'rejection_reason' => null,
                'delivery_days'   => $data['delivery_days'] ?? $order['delivery_days'],
                'conditions'      => $data['conditions'] ?? $order['conditions'],
            ]);

            $this->audit->log('AVENANT_BC', 'purchase_order', $poId, $snapshot, [
                'version'    => $newVersion,
                'motif'      => $reason,
                'nouvelle_validation' => $increased,
                'total_ttc'  => $totals['total_ttc'],
            ], $userId);

            return ['version' => $newVersion, 'requires_approval' => $increased];
        });
    }

    public function restorePreviousVersion(int $poId, int $userId, bool $ownTransaction = true): void
    {
        $callback = function () use ($poId, $userId): void {
            $order = $this->lockRow('purchase_order', $poId);
            $snapshotRow = $this->db->table('purchase_order_version')
                ->where('purchase_order_id', $poId)
                ->where('version <', (int) $order['version'])
                ->orderBy('version', 'DESC')
                ->get()
                ->getRowArray();

            if (! $snapshotRow) {
                return;
            }

            $snapshot = json_decode($snapshotRow['snapshot'], true);
            if (! is_array($snapshot)) {
                return;
            }

            $header = $snapshot['header'] ?? [];
            $this->db->table('purchase_order')->where('id', $poId)->update([
                'status'           => 'APPROUVE',
                'version'          => (int) ($snapshot['version'] ?? $snapshotRow['version']),
                'subtotal_ht'      => $header['subtotal_ht'] ?? $order['subtotal_ht'],
                'tax_total'        => $header['tax_total'] ?? $order['tax_total'],
                'total_ttc'        => $header['total_ttc'] ?? $order['total_ttc'],
                'delivery_days'    => $header['delivery_days'] ?? null,
                'conditions'       => $header['conditions'] ?? null,
                'rejection_reason' => null,
                'approved_at'      => $this->now(),
            ]);

            $current = $this->db->table('purchase_order_line')->where('purchase_order_id', $poId)->get()->getResultArray();
            $currentById = [];
            foreach ($current as $line) {
                $currentById[(int) $line['id']] = $line;
            }

            foreach (($snapshot['lines'] ?? []) as $line) {
                $id = (int) ($line['id'] ?? 0);
                if ($id > 0 && isset($currentById[$id])) {
                    $this->db->table('purchase_order_line')->where('id', $id)->update([
                        'quantity_ordered' => $line['quantity_ordered'],
                        'unit_price'       => $line['unit_price'],
                        'tax_rate'         => $line['tax_rate'],
                        'line_total_ht'    => $line['line_total_ht'],
                    ]);
                }
            }

            $this->audit->log('RESTAURATION_VERSION_BC', 'purchase_order', $poId, null, [
                'version_restauree' => (int) ($snapshot['version'] ?? $snapshotRow['version']),
            ], $userId);
        };

        if ($ownTransaction) {
            $this->runInTransaction($callback);
        } else {
            $callback();
        }
    }

    public function close(int $poId, ?string $reason, int $userId): void
    {
        $this->runInTransaction(function () use ($poId, $reason, $userId): void {
            $order = $this->lockRow('purchase_order', $poId);
            if (! in_array($order['status'], ['APPROUVE', 'CLOTURE'], true)) {
                throw new DomainException('Seul un BC approuvé peut être clôturé.');
            }
            if ($order['reception_status'] !== 'TOTAL' && trim((string) $reason) === '') {
                throw new DomainException('La clôture avec reliquat nécessite un motif.');
            }

            $this->db->table('purchase_order')->where('id', $poId)->update([
                'status'    => 'CLOTURE',
                'closed_at' => $this->now(),
            ]);
            $this->audit->log('CLOTURE_BC', 'purchase_order', $poId, ['status' => $order['status']], [
                'status' => 'CLOTURE',
                'motif'  => $reason,
            ], $userId);
        });
    }

    public function cancel(int $poId, string $reason, int $userId): void
    {
        $this->assertNotEmpty($reason, 'Le motif d\'annulation est obligatoire.');

        $this->runInTransaction(function () use ($poId, $reason, $userId): void {
            $order = $this->lockRow('purchase_order', $poId);
            if (in_array($order['status'], ['ANNULE', 'CLOTURE'], true)) {
                throw new DomainException('Ce bon de commande ne peut plus être annulé.');
            }

            $receipts = $this->db->table('receipt')
                ->where('purchase_order_id', $poId)
                ->where('status', 'VALIDEE')
                ->countAllResults();
            if ($receipts > 0) {
                throw new DomainException('Impossible d\'annuler un BC ayant des réceptions validées.');
            }

            $this->db->table('purchase_order')->where('id', $poId)->update([
                'status'              => 'ANNULE',
                'cancellation_reason' => trim($reason),
            ]);
            $this->audit->log('ANNULATION_BC', 'purchase_order', $poId, ['status' => $order['status']], [
                'status' => 'ANNULE',
                'motif'  => $reason,
            ], $userId);

            $this->refreshRequestStatus((int) $order['purchase_request_id'], $userId, false);
        });
    }

    public function recomputeTotals(int $poId): array
    {
        $lines = $this->db->table('purchase_order_line')->where('purchase_order_id', $poId)->get()->getResultArray();
        $totals = TotalsCalculator::fromLines(array_map(static fn (array $line): array => [
            'quantity'   => $line['quantity_ordered'],
            'unit_price' => $line['unit_price'],
            'tax_rate'   => $line['tax_rate'],
        ], $lines));

        $this->db->table('purchase_order')->where('id', $poId)->update([
            'subtotal_ht' => $totals['subtotal_ht'],
            'tax_total'   => $totals['tax_total'],
            'total_ttc'   => $totals['total_ttc'],
        ]);

        return $totals;
    }

    public function orderedQtyForRequestLine(int $requestLineId, ?int $excludePoId = null): string
    {
        $builder = $this->db->table('purchase_order_line pol')
            ->selectSum('pol.quantity_ordered', 'total')
            ->join('purchase_order po', 'po.id = pol.purchase_order_id')
            ->where('pol.purchase_request_line_id', $requestLineId)
            ->where('po.status !=', 'ANNULE');

        if ($excludePoId !== null) {
            $builder->where('po.id !=', $excludePoId);
        }

        $row = $builder->get()->getRowArray();

        return $row['total'] ?? '0.000';
    }

    /**
     * Passe la DA à COMMANDE quand toutes ses lignes sont entièrement commandées
     * par des BC approuvés/clôturés, sinon repasse à APPROUVE.
     */
    public function refreshRequestStatus(int $requestId, int $userId, bool $ownTransaction = true): void
    {
        $callback = function () use ($requestId, $userId): void {
            $request = $this->db->table('purchase_request')->where('id', $requestId)->get()->getRowArray();
            if (! $request || ! in_array($request['status'], ['APPROUVE', 'COMMANDE'], true)) {
                return;
            }

            $lines = $this->db->table('purchase_request_line')->where('purchase_request_id', $requestId)->get()->getResultArray();
            $allOrdered = $lines !== [];

            foreach ($lines as $line) {
                $row = $this->db->table('purchase_order_line pol')
                    ->selectSum('pol.quantity_ordered', 'total')
                    ->join('purchase_order po', 'po.id = pol.purchase_order_id')
                    ->where('pol.purchase_request_line_id', (int) $line['id'])
                    ->whereIn('po.status', ['APPROUVE', 'CLOTURE'])
                    ->get()
                    ->getRowArray();
                $ordered = $row['total'] ?? '0.000';
                if (Decimal::compare($ordered, $line['quantity'], Decimal::QTY_SCALE) < 0) {
                    $allOrdered = false;
                    break;
                }
            }

            $newStatus = $allOrdered ? 'COMMANDE' : 'APPROUVE';
            if ($newStatus !== $request['status']) {
                $this->db->table('purchase_request')->where('id', $requestId)->update(['status' => $newStatus]);
                $this->audit->log('CHANGEMENT_STATUT_DA', 'purchase_request', $requestId, [
                    'status' => $request['status'],
                ], ['status' => $newStatus], $userId);
            }
        };

        if ($ownTransaction) {
            $this->runInTransaction($callback);
        } else {
            $callback();
        }
    }

    protected function snapshot(array $order, array $lines): array
    {
        return [
            'version' => (int) $order['version'],
            'header'  => [
                'supplier_id'     => (int) $order['supplier_id'],
                'subtotal_ht'     => $order['subtotal_ht'],
                'tax_total'       => $order['tax_total'],
                'total_ttc'       => $order['total_ttc'],
                'delivery_days'   => $order['delivery_days'],
                'conditions'      => $order['conditions'],
                'status'          => $order['status'],
            ],
            'lines' => array_map(static fn (array $line): array => [
                'id'               => (int) $line['id'],
                'quantity_ordered' => $line['quantity_ordered'],
                'unit_price'       => $line['unit_price'],
                'tax_rate'         => $line['tax_rate'],
                'line_total_ht'    => $line['line_total_ht'],
            ], $lines),
        ];
    }

    protected function supplierIdForProforma(int $proformaId): int
    {
        $row = $this->db->table('proforma')->select('supplier_id')->where('id', $proformaId)->get()->getRowArray();

        return (int) ($row['supplier_id'] ?? 0);
    }
}
