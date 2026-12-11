<?php

namespace App\Services\Achat;

use App\Libraries\Decimal;
use App\Libraries\TotalsCalculator;
use DomainException;

class PurchaseRequestService extends BaseAchatService
{
    public function list(array $filters = []): array
    {
        $builder = $this->db->table('purchase_request pr')
            ->select('pr.*, cc.label AS cost_center_label, cc.code AS cost_center_code,
                      u.full_name AS requester_name, s.name AS supplier_name')
            ->join('cost_center cc', 'cc.id = pr.cost_center_id')
            ->join('app_user u', 'u.id = pr.requester_id')
            ->join('proforma p', 'p.id = pr.selected_proforma_id', 'left')
            ->join('supplier s', 's.id = p.supplier_id', 'left')
            ->orderBy('pr.created_at', 'DESC');

        if (! empty($filters['status'])) {
            $builder->where('pr.status', $filters['status']);
        }
        if (! empty($filters['requester_id'])) {
            $builder->where('pr.requester_id', (int) $filters['requester_id']);
        }
        if (! empty($filters['cost_center_id'])) {
            $builder->where('pr.cost_center_id', (int) $filters['cost_center_id']);
        }
        if (! empty($filters['search'])) {
            $builder->groupStart()
                ->like('pr.reference', $filters['search'])
                ->orLike('pr.need_description', $filters['search'])
                ->groupEnd();
        }

        return $builder->get()->getResultArray();
    }

    public function find(int $id): ?array
    {
        $request = $this->db->table('purchase_request pr')
            ->select('pr.*, cc.label AS cost_center_label, cc.code AS cost_center_code,
                      u.full_name AS requester_name, u.username AS requester_username,
                      s.name AS selected_supplier_name, p.reference AS selected_proforma_reference,
                      p.total_ht AS selected_proforma_total')
            ->join('cost_center cc', 'cc.id = pr.cost_center_id')
            ->join('app_user u', 'u.id = pr.requester_id')
            ->join('proforma p', 'p.id = pr.selected_proforma_id', 'left')
            ->join('supplier s', 's.id = p.supplier_id', 'left')
            ->where('pr.id', $id)
            ->get()
            ->getRowArray();

        if (! $request) {
            return null;
        }

        $request['lines'] = $this->db->table('purchase_request_line l')
            ->select('l.*, p.code AS product_code, p.label AS product_label, p.unit')
            ->join('product p', 'p.id = l.product_id')
            ->where('l.purchase_request_id', $id)
            ->orderBy('l.id')
            ->get()
            ->getResultArray();

        $request['proformas'] = $this->db->table('proforma pf')
            ->select('pf.*, s.name AS supplier_name, s.code AS supplier_code')
            ->join('supplier s', 's.id = pf.supplier_id')
            ->where('pf.purchase_request_id', $id)
            ->orderBy('pf.total_ht')
            ->get()
            ->getResultArray();

        foreach ($request['proformas'] as &$proforma) {
            $proforma['lines'] = $this->db->table('proforma_line pl')
                ->select('pl.*, prl.product_id, prd.label AS product_label, prd.unit')
                ->join('purchase_request_line prl', 'prl.id = pl.purchase_request_line_id')
                ->join('product prd', 'prd.id = prl.product_id')
                ->where('pl.proforma_id', $proforma['id'])
                ->orderBy('pl.id')
                ->get()
                ->getResultArray();
        }
        unset($proforma);

        $request['budget_checks'] = $this->db->table('budget_check bc')
            ->select('bc.*, u.full_name AS checker_name')
            ->join('app_user u', 'u.id = bc.checked_by')
            ->where('bc.purchase_request_id', $id)
            ->orderBy('bc.checked_at', 'DESC')
            ->get()
            ->getResultArray();

        $request['approvals'] = $this->db->table('approval_step a')
            ->select('a.*, u.full_name AS approver_name')
            ->join('app_user u', 'u.id = a.approver_id')
            ->where('a.document_type', 'DA')
            ->where('a.document_id', $id)
            ->orderBy('a.document_version')
            ->orderBy('a.decided_at')
            ->get()
            ->getResultArray();

        $request['orders'] = $this->db->table('purchase_order po')
            ->select('po.*, s.name AS supplier_name')
            ->join('supplier s', 's.id = po.supplier_id')
            ->where('po.purchase_request_id', $id)
            ->orderBy('po.created_at')
            ->get()
            ->getResultArray();

        $cheapest = null;
        foreach ($request['proformas'] as $proforma) {
            if ($cheapest === null || Decimal::compare($proforma['total_ht'], $cheapest['total_ht']) < 0) {
                $cheapest = $proforma;
            }
        }
        $request['cheapest_proforma_id'] = $cheapest['id'] ?? null;

        return $request;
    }

    public function create(array $data, int $userId): int
    {
        $this->assertNotEmpty($data['need_description'] ?? null, 'La description du besoin est obligatoire.');
        $this->assertNotEmpty($data['justification'] ?? null, 'La justification est obligatoire.');
        $this->assertNotEmpty($data['requested_date'] ?? null, 'La date souhaitée est obligatoire.');
        $this->assertNotEmpty($data['cost_center_id'] ?? null, 'Le centre de coût est obligatoire.');

        $lines = $this->normalizeLines($data['lines'] ?? []);
        if ($lines === []) {
            throw new DomainException('La demande doit contenir au moins une ligne.');
        }

        $costCenter = $this->db->table('cost_center')->where('id', (int) $data['cost_center_id'])->get()->getRowArray();
        if (! $costCenter) {
            throw new DomainException('Centre de coût invalide.');
        }

        $fiscalYear = (int) date('Y', strtotime((string) $data['requested_date']));
        $total      = '0.00';
        foreach ($lines as &$line) {
            $line['line_total'] = TotalsCalculator::lineTotalHt($line['quantity'], $line['estimated_unit_price']);
            $total              = Decimal::add($total, $line['line_total'], Decimal::AMOUNT_SCALE);
        }
        unset($line);

        return $this->runInTransaction(function () use ($data, $userId, $fiscalYear, $lines, $total): int {
            $reference = $this->nextNumber('DA', $fiscalYear);

            $this->db->table('purchase_request')->insert([
                'reference'         => $reference,
                'requester_id'      => $userId,
                'cost_center_id'    => (int) $data['cost_center_id'],
                'fiscal_year'       => $fiscalYear,
                'need_description'  => trim((string) $data['need_description']),
                'justification'     => trim((string) $data['justification']),
                'requested_date'    => $data['requested_date'],
                'status'            => 'BROUILLON',
                'total_ht'          => $total,
            ]);
            $id = (int) $this->db->insertID();

            foreach ($lines as $line) {
                $this->db->table('purchase_request_line')->insert([
                    'purchase_request_id'  => $id,
                    'product_id'           => $line['product_id'],
                    'description'          => $line['description'],
                    'quantity'             => $line['quantity'],
                    'estimated_unit_price' => $line['estimated_unit_price'],
                    'line_total'           => $line['line_total'],
                ]);
            }

            $this->audit->log('CREATION_DA', 'purchase_request', $id, null, [
                'reference' => $reference,
                'status'    => 'BROUILLON',
                'total_ht'  => $total,
            ], $userId);

            return $id;
        });
    }

    public function updateDraft(int $id, array $data, int $userId): void
    {
        $this->runInTransaction(function () use ($id, $data, $userId): void {
            $request = $this->lockRow('purchase_request', $id);
            $this->assertOwnerOrAdmin($request, $userId);

            if ($request['status'] !== 'BROUILLON') {
                throw new DomainException('Seule une demande en brouillon peut être modifiée.');
            }

            $lines = $this->normalizeLines($data['lines'] ?? []);
            if ($lines === []) {
                throw new DomainException('La demande doit contenir au moins une ligne.');
            }

            $total = '0.00';
            foreach ($lines as &$line) {
                $line['line_total'] = TotalsCalculator::lineTotalHt($line['quantity'], $line['estimated_unit_price']);
                $total              = Decimal::add($total, $line['line_total'], Decimal::AMOUNT_SCALE);
            }
            unset($line);

            $old = $this->find($id);
            $this->db->table('purchase_request')->where('id', $id)->update([
                'need_description' => trim((string) $data['need_description']),
                'justification'    => trim((string) $data['justification']),
                'requested_date'   => $data['requested_date'],
                'cost_center_id'   => (int) $data['cost_center_id'],
                'fiscal_year'      => (int) date('Y', strtotime((string) $data['requested_date'])),
                'total_ht'         => $total,
            ]);

            $this->db->table('purchase_request_line')->where('purchase_request_id', $id)->delete();
            foreach ($lines as $line) {
                $this->db->table('purchase_request_line')->insert([
                    'purchase_request_id'  => $id,
                    'product_id'           => $line['product_id'],
                    'description'          => $line['description'],
                    'quantity'             => $line['quantity'],
                    'estimated_unit_price' => $line['estimated_unit_price'],
                    'line_total'           => $line['line_total'],
                ]);
            }

            $this->audit->log('MODIFICATION_DA', 'purchase_request', $id, $old, [
                'total_ht' => $total,
            ], $userId);
        });
    }

    public function submit(int $id, int $userId): void
    {
        $this->runInTransaction(function () use ($id, $userId): void {
            $request = $this->lockRow('purchase_request', $id);
            $this->assertOwnerOrAdmin($request, $userId);

            if ($request['status'] !== 'BROUILLON') {
                throw new DomainException('Seule une demande en brouillon peut être soumise.');
            }

            $count = $this->db->table('purchase_request_line')->where('purchase_request_id', $id)->countAllResults();
            if ($count < 1) {
                throw new DomainException('Impossible de soumettre une demande sans ligne.');
            }

            $this->assertNotEmpty($request['need_description'], 'La description du besoin est obligatoire.');
            $this->assertNotEmpty($request['justification'], 'La justification est obligatoire.');

            $this->db->table('purchase_request')->where('id', $id)->update([
                'status'       => 'SOUMIS',
                'submitted_at' => $this->now(),
                'rejection_reason' => null,
            ]);

            $this->audit->log('SOUMISSION_DA', 'purchase_request', $id, ['status' => 'BROUILLON'], ['status' => 'SOUMIS'], $userId);
        });
    }

    public function duplicate(int $id, int $userId): int
    {
        $request = $this->find($id);
        if (! $request) {
            throw new DomainException('Demande introuvable.');
        }
        if ($request['status'] !== 'REJETE') {
            throw new DomainException('Seule une demande rejetée peut être dupliquée en brouillon.');
        }

        return $this->runInTransaction(function () use ($request, $userId): int {
            $fiscalYear = (int) date('Y');
            $reference  = $this->nextNumber('DA', $fiscalYear);

            $this->db->table('purchase_request')->insert([
                'reference'          => $reference,
                'requester_id'       => $userId,
                'cost_center_id'     => $request['cost_center_id'],
                'fiscal_year'        => $fiscalYear,
                'need_description'   => $request['need_description'],
                'justification'      => $request['justification'],
                'requested_date'     => $request['requested_date'],
                'status'             => 'BROUILLON',
                'total_ht'           => $request['total_ht'],
                'duplicated_from_id' => $request['id'],
            ]);
            $newId = (int) $this->db->insertID();

            foreach ($request['lines'] as $line) {
                $this->db->table('purchase_request_line')->insert([
                    'purchase_request_id'  => $newId,
                    'product_id'           => $line['product_id'],
                    'description'          => $line['description'],
                    'quantity'             => $line['quantity'],
                    'estimated_unit_price' => $line['estimated_unit_price'],
                    'line_total'           => $line['line_total'],
                ]);
            }

            $this->audit->log('DUPLICATION_DA', 'purchase_request', $newId, ['source_id' => $id], [
                'reference' => $reference,
                'status'    => 'BROUILLON',
            ], $userId);

            return $newId;
        });
    }

    public function cancel(int $id, string $reason, int $userId): void
    {
        $this->runInTransaction(function () use ($id, $reason, $userId): void {
            $request = $this->lockRow('purchase_request', $id);
            $this->assertOwnerOrAdmin($request, $userId);
            $this->assertNotEmpty($reason, 'Le motif d\'annulation est obligatoire.');

            if (! in_array($request['status'], ['BROUILLON', 'SOUMIS'], true)) {
                throw new DomainException('Cette demande ne peut plus être annulée.');
            }
            if ($this->db->table('purchase_order')->where('purchase_request_id', $id)->where('status !=', 'ANNULE')->countAllResults() > 0) {
                throw new DomainException('Un bon de commande existe déjà pour cette demande.');
            }

            $this->db->table('purchase_request')->where('id', $id)->update([
                'status'              => 'ANNULE',
                'cancellation_reason' => trim($reason),
            ]);

            $this->audit->log('ANNULATION_DA', 'purchase_request', $id, ['status' => $request['status']], [
                'status' => 'ANNULE',
                'motif'  => $reason,
            ], $userId);
        });
    }

    public function addProforma(int $requestId, array $data, int $userId): int
    {
        $request = $this->find($requestId);
        if (! $request) {
            throw new DomainException('Demande introuvable.');
        }
        if ($request['status'] !== 'SOUMIS') {
            throw new DomainException('Les pro-formas ne peuvent être saisies que sur une demande soumise.');
        }

        $this->assertNotEmpty($data['supplier_id'] ?? null, 'Le fournisseur est obligatoire.');
        $this->assertNotEmpty($data['reference'] ?? null, 'La référence de la pro-forma est obligatoire.');

        $supplier = $this->db->table('supplier')->where('id', (int) $data['supplier_id'])->where('is_active', true)->get()->getRowArray();
        if (! $supplier) {
            throw new DomainException('Fournisseur invalide.');
        }

        $existing = $this->db->table('proforma')
            ->where('purchase_request_id', $requestId)
            ->where('supplier_id', (int) $data['supplier_id'])
            ->where('reference', trim((string) $data['reference']))
            ->countAllResults();
        if ($existing > 0) {
            throw new DomainException('Cette pro-forma existe déjà pour ce fournisseur.');
        }

        $inputLines = $data['lines'] ?? [];
        $lines      = [];
        $total      = '0.00';

        foreach ($request['lines'] as $requestLine) {
            $input = $inputLines[$requestLine['id']] ?? [];
            $unitPrice = $input['unit_price'] ?? $requestLine['estimated_unit_price'];
            $this->assertNotNegative($unitPrice, 'Le prix unitaire ne peut pas être négatif.');
            $this->assertPositive($requestLine['quantity'], 'Quantité de ligne invalide.', Decimal::QTY_SCALE);

            $taxRateId = (int) ($input['tax_rate_id'] ?? 0);
            $taxRate   = null;
            if ($taxRateId > 0) {
                $taxRate = $this->db->table('tax_rate')->where('id', $taxRateId)->where('is_active', true)->get()->getRowArray();
            }
            if (! $taxRate) {
                $default = $this->db->table('product p')
                    ->select('tr.id, tr.rate')
                    ->join('tax_rate tr', 'tr.id = p.default_tax_rate_id', 'left')
                    ->where('p.id', $requestLine['product_id'])
                    ->get()
                    ->getRowArray();
                $taxRate = $default ?: ['id' => null, 'rate' => 20.00];
                $taxRateId = (int) ($taxRate['id'] ?? 0);
                if ($taxRateId === 0) {
                    $fallback = $this->db->table('tax_rate')->where('is_active', true)->orderBy('rate', 'DESC')->get()->getRowArray();
                    $taxRateId = (int) ($fallback['id'] ?? 0);
                    $taxRate['rate'] = $fallback['rate'] ?? 20.00;
                }
            }

            $lineTotal = TotalsCalculator::lineTotalHt($requestLine['quantity'], $unitPrice);
            $total     = Decimal::add($total, $lineTotal, Decimal::AMOUNT_SCALE);

            $lines[] = [
                'purchase_request_line_id' => (int) $requestLine['id'],
                'quantity'                 => $requestLine['quantity'],
                'unit_price'               => $this->numeric($unitPrice),
                'tax_rate_id'              => $taxRateId,
                'tax_rate'                 => $this->numeric($taxRate['rate']),
                'line_total_ht'            => $lineTotal,
            ];
        }

        return $this->runInTransaction(function () use ($requestId, $data, $userId, $lines, $total): int {
            $this->db->table('proforma')->insert([
                'purchase_request_id' => $requestId,
                'supplier_id'         => (int) $data['supplier_id'],
                'reference'           => trim((string) $data['reference']),
                'received_at'         => $data['received_at'] ?: $this->today(),
                'delivery_days'       => $data['delivery_days'] !== '' ? (int) $data['delivery_days'] : null,
                'quality_note'        => $data['quality_note'] ?? null,
                'conditions'          => $data['conditions'] ?? null,
                'currency'            => 'MGA',
                'total_ht'            => $total,
                'created_by'          => $userId,
            ]);
            $proformaId = (int) $this->db->insertID();

            foreach ($lines as $line) {
                $line['proforma_id'] = $proformaId;
                $this->db->table('proforma_line')->insert($line);
            }

            $this->audit->log('SAISIE_PROFORMA', 'proforma', $proformaId, null, [
                'purchase_request_id' => $requestId,
                'supplier_id'         => (int) $data['supplier_id'],
                'reference'           => trim((string) $data['reference']),
                'total_ht'            => $total,
            ], $userId);

            return $proformaId;
        });
    }

    public function selectProforma(int $requestId, int $proformaId, ?string $justification, int $userId): void
    {
        $this->runInTransaction(function () use ($requestId, $proformaId, $justification, $userId): void {
            $request = $this->lockRow('purchase_request', $requestId);
            if ($request['status'] !== 'SOUMIS') {
                throw new DomainException('La pro-forma ne peut être retenue que sur une demande soumise.');
            }

            $proforma = $this->db->table('proforma')
                ->where('id', $proformaId)
                ->where('purchase_request_id', $requestId)
                ->get()
                ->getRowArray();
            if (! $proforma) {
                throw new DomainException('Pro-forma introuvable pour cette demande.');
            }

            $cheapest = $this->db->table('proforma')
                ->where('purchase_request_id', $requestId)
                ->orderBy('total_ht', 'ASC')
                ->get()
                ->getRowArray();

            if ($cheapest && (int) $cheapest['id'] !== $proformaId
                && Decimal::compare($proforma['total_ht'], $cheapest['total_ht']) > 0) {
                if (trim((string) $justification) === '') {
                    throw new DomainException('La pro-forma retenue n\'est pas la moins chère : une justification est obligatoire.');
                }
            }

            $this->db->table('proforma')->where('purchase_request_id', $requestId)->update([
                'is_selected' => false,
            ]);
            $this->db->table('proforma')->where('id', $proformaId)->update([
                'is_selected'            => true,
                'selection_justification' => $justification !== null ? trim($justification) : null,
            ]);
            $this->db->table('purchase_request')->where('id', $requestId)->update([
                'selected_proforma_id' => $proformaId,
                'total_ht'             => $proforma['total_ht'],
            ]);

            $this->audit->log('SELECTION_PROFORMA', 'purchase_request', $requestId, [
                'selected_proforma_id' => $request['selected_proforma_id'],
            ], [
                'selected_proforma_id' => $proformaId,
                'total_ht'             => $proforma['total_ht'],
                'justification'        => $justification,
            ], $userId);
        });
    }

    public function budgetCheck(int $requestId, ?string $note, int $userId): array
    {
        return $this->runInTransaction(function () use ($requestId, $note, $userId): array {
            $request = $this->lockRow('purchase_request', $requestId);
            if ($request['status'] !== 'SOUMIS') {
                throw new DomainException('Le contrôle budgétaire se fait sur une demande soumise.');
            }
            if (empty($request['selected_proforma_id'])) {
                throw new DomainException('Sélectionnez d\'abord la pro-forma retenue.');
            }

            $proforma = $this->db->table('proforma')->where('id', (int) $request['selected_proforma_id'])->get()->getRowArray();
            if (! $proforma) {
                throw new DomainException('Pro-forma retenue introuvable.');
            }

            $budget = $this->db->table('budget')
                ->where('cost_center_id', (int) $request['cost_center_id'])
                ->where('fiscal_year', (int) $request['fiscal_year'])
                ->get()
                ->getRowArray();

            $budgetAmount = $budget['amount'] ?? '0.00';
            $committed    = $this->committedFor($request['cost_center_id'], $request['fiscal_year'], $requestId);
            $available    = Decimal::sub($budgetAmount, $committed, Decimal::AMOUNT_SCALE);
            $requested    = $proforma['total_ht'];
            $status       = Decimal::compare($available, $requested, Decimal::AMOUNT_SCALE) >= 0 ? 'OK' : 'INSUFFISANT';

            $this->db->table('budget_check')->insert([
                'purchase_request_id' => $requestId,
                'cost_center_id'      => (int) $request['cost_center_id'],
                'fiscal_year'         => (int) $request['fiscal_year'],
                'budget_amount'       => $budgetAmount,
                'committed_before'    => $committed,
                'requested_amount'    => $requested,
                'available_amount'    => $available,
                'status'              => $status,
                'note'                => $note,
                'checked_by'          => $userId,
                'checked_at'          => $this->now(),
            ]);
            $checkId = (int) $this->db->insertID();

            $this->audit->log('CONTROLE_BUDGET', 'purchase_request', $requestId, null, [
                'budget_check_id' => $checkId,
                'status'          => $status,
                'disponible'      => $available,
                'demande'         => $requested,
            ], $userId);

            return [
                'id'               => $checkId,
                'status'           => $status,
                'budget_amount'    => $budgetAmount,
                'committed_before' => $committed,
                'requested_amount' => $requested,
                'available_amount' => $available,
            ];
        });
    }

    public function committedFor($costCenterId, $fiscalYear, ?int $excludeRequestId = null): string
    {
        $builder = $this->db->table('purchase_request')
            ->selectSum('total_ht', 'total')
            ->where('cost_center_id', (int) $costCenterId)
            ->where('fiscal_year', (int) $fiscalYear)
            ->whereIn('status', ['APPROUVE', 'COMMANDE']);

        if ($excludeRequestId !== null) {
            $builder->where('id !=', $excludeRequestId);
        }

        $row = $builder->get()->getRowArray();

        return $row['total'] ?? '0.00';
    }

    public function assertReadyForApproval(int $requestId): array
    {
        $request = $this->find($requestId);
        if (! $request) {
            throw new DomainException('Demande introuvable.');
        }
        if ($request['status'] !== 'SOUMIS') {
            throw new DomainException('Cette demande n\'est pas en attente d\'approbation.');
        }
        if (empty($request['selected_proforma_id'])) {
            throw new DomainException('Aucune pro-forma retenue : l\'approbation est impossible.');
        }

        $minProformas = max(1, $this->settingInt('MIN_PROFORMAS', 1));
        if (count($request['proformas']) < $minProformas) {
            throw new DomainException('Nombre minimum de pro-formas non atteint (' . $minProformas . ').');
        }

        if ($this->settingBool('BUDGET_CHECK_REQUIRED', true)) {
            $check = $this->db->table('budget_check')
                ->where('purchase_request_id', $requestId)
                ->orderBy('checked_at', 'DESC')
                ->orderBy('id', 'DESC')
                ->get()
                ->getRowArray();
            if (! $check) {
                throw new DomainException('Contrôle budgétaire obligatoire : aucun contrôle enregistré.');
            }
            if ($check['status'] !== 'OK') {
                throw new DomainException('Budget insuffisant : la demande ne peut pas être approuvée.');
            }
        }

        return $request;
    }

    protected function normalizeLines(array $input): array
    {
        $lines = [];
        foreach ($input as $line) {
            if (empty($line['product_id'])) {
                continue;
            }
            $quantity = $line['quantity'] ?? null;
            $price    = $line['estimated_unit_price'] ?? 0;
            $this->assertPositive($quantity, 'Chaque ligne doit avoir une quantité positive.', Decimal::QTY_SCALE);
            $this->assertNotNegative($price, 'Le prix estimé ne peut pas être négatif.');

            $product = $this->db->table('product')->where('id', (int) $line['product_id'])->where('is_active', true)->get()->getRowArray();
            if (! $product) {
                throw new DomainException('Article invalide.');
            }

            $lines[] = [
                'product_id'             => (int) $line['product_id'],
                'description'            => $line['description'] ?? null,
                'quantity'               => $this->numericQty($quantity),
                'estimated_unit_price'   => $this->numeric($price),
            ];
        }

        return $lines;
    }

    protected function assertOwnerOrAdmin(array $request, int $userId): void
    {
        if ((int) $request['requester_id'] !== $userId && ! $this->isAdmin()) {
            throw new DomainException('Seul le demandeur (ou un administrateur) peut effectuer cette action.');
        }
    }
}
