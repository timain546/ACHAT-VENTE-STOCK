<?php

namespace App\Services\Achat;

use App\Libraries\ApprovalPolicy;
use App\Libraries\Decimal;
use DomainException;

class ApprovalService extends BaseAchatService
{
    /**
     * @return list<array{level: int, max_amount: string|null, label: string}>
     */
    public function levels(): array
    {
        return $this->db->table('approval_level')
            ->select('level, max_amount, label')
            ->where('is_active', true)
            ->orderBy('level')
            ->get()
            ->getResultArray();
    }

    public function requiredLevelsForDocument(string $type, int $documentId): array
    {
        $document = $this->documentRow($type, $documentId);
        if (! $document) {
            throw new DomainException('Document introuvable.');
        }

        return $this->requiredLevelsForRow($type, $document);
    }

    protected function requiredLevelsForRow(string $type, array $document): array
    {
        $base   = strtoupper($this->setting('APPROVAL_AMOUNT_BASE', 'HT'));
        $amount = '0.00';

        if ($type === 'DA') {
            if (! empty($document['selected_proforma_id'])) {
                $amount = $base === 'TTC'
                    ? $this->proformaTotalTtc((int) $document['selected_proforma_id'])
                    : (string) $document['total_ht'];
            } else {
                $amount = (string) $document['total_ht'];
            }
        } elseif ($type === 'BC') {
            $amount = $base === 'TTC' ? (string) $document['total_ttc'] : (string) $document['subtotal_ht'];
        }

        return ApprovalPolicy::requiredLevels(
            $this->levels(),
            $amount,
            $this->settingBool('APPROVAL_CUMULATIVE', true)
        );
    }

    protected function proformaTotalTtc(int $proformaId): string
    {
        $lines = $this->db->table('proforma_line')->where('proforma_id', $proformaId)->get()->getResultArray();
        $total = '0.00';
        foreach ($lines as $line) {
            $tax   = Decimal::pct($line['line_total_ht'], $line['tax_rate'], Decimal::AMOUNT_SCALE, Decimal::AMOUNT_SCALE);
            $total = Decimal::add($total, $line['line_total_ht'], Decimal::AMOUNT_SCALE);
            $total = Decimal::add($total, $tax, Decimal::AMOUNT_SCALE);
        }

        return $total;
    }

    public function amountForDocument(string $type, int $documentId): string
    {
        $document = $this->documentRow($type, $documentId);
        if (! $document) {
            return '0.00';
        }
        $base = strtoupper($this->setting('APPROVAL_AMOUNT_BASE', 'HT'));

        if ($type === 'DA') {
            if (! empty($document['selected_proforma_id'])) {
                return $base === 'TTC' ? $this->proformaTotalTtc((int) $document['selected_proforma_id']) : (string) $document['total_ht'];
            }

            return (string) $document['total_ht'];
        }

        return $base === 'TTC' ? (string) $document['total_ttc'] : (string) $document['subtotal_ht'];
    }

    public function history(string $type, int $documentId, ?int $version = null): array
    {
        $builder = $this->db->table('approval_step a')
            ->select('a.*, u.full_name AS approver_name, u.username')
            ->join('app_user u', 'u.id = a.approver_id')
            ->where('a.document_type', $type)
            ->where('a.document_id', $documentId)
            ->orderBy('a.document_version')
            ->orderBy('a.decided_at');

        if ($version !== null) {
            $builder->where('a.document_version', $version);
        }

        return $builder->get()->getResultArray();
    }

    public function approvedLevels(string $type, int $documentId, int $version): array
    {
        return array_map('intval', array_column(
            $this->db->table('approval_step')
                ->select('level')
                ->where('document_type', $type)
                ->where('document_id', $documentId)
                ->where('document_version', $version)
                ->where('decision', 'APPROUVE')
                ->get()
                ->getResultArray(),
            'level'
        ));
    }

    public function approve(string $type, int $documentId, int $level, int $userId, ?string $motif = null): array
    {
        return $this->runInTransaction(function () use ($type, $documentId, $level, $userId, $motif): array {
            [$table, $document] = $this->lockDocument($type, $documentId);

            if ($document['status'] !== 'SOUMIS') {
                throw new DomainException('Ce document n\'est pas en attente d\'approbation.');
            }

            if ($type === 'DA') {
                (new PurchaseRequestService($this->db))->assertReadyForApproval($documentId);
            }

            $version = $type === 'DA' ? 1 : (int) $document['version'];
            $this->assertApproverAllowed($type, $document, $level, $userId);

            $required = $this->requiredLevelsForRow($type, $document);
            $approved = $this->approvedLevels($type, $documentId, $version);
            $next     = ApprovalPolicy::nextLevel($required, $approved);

            if ($next === null) {
                throw new DomainException('Toutes les validations requises sont déjà acquises.');
            }
            if ((int) $level !== $next) {
                throw new DomainException('Niveau d\'approbation non attendu : le niveau ' . $next . ' doit être validé en premier.');
            }

            $this->db->table('approval_step')->insert([
                'document_type'    => $type,
                'document_id'      => $documentId,
                'document_version' => $version,
                'level'            => $level,
                'approver_id'      => $userId,
                'decision'         => 'APPROUVE',
                'motif'            => $motif,
                'decided_at'       => $this->now(),
            ]);

            $approved[] = $level;
            $complete   = ApprovalPolicy::isComplete($required, $approved);

            if ($complete) {
                if ($type === 'DA') {
                    $this->db->table('purchase_request')->where('id', $documentId)->update([
                        'status'      => 'APPROUVE',
                        'approved_at' => $this->now(),
                    ]);
                } else {
                    $this->db->table('purchase_order')->where('id', $documentId)->update([
                        'status'           => 'APPROUVE',
                        'approved_at'     => $this->now(),
                        'rejection_reason' => null,
                    ]);

                    $poService = new PurchaseOrderService($this->db);
                    $poService->refreshRequestStatus((int) $document['purchase_request_id'], $userId, false);
                }
            }

            $this->audit->log('APPROBATION_' . $type, $type === 'DA' ? 'purchase_request' : 'purchase_order', $documentId, null, [
                'level'    => $level,
                'decision' => 'APPROUVE',
                'complet'  => $complete,
                'motif'    => $motif,
            ], $userId);

            return ['complete' => $complete, 'required' => $required, 'approved' => $approved];
        });
    }

    public function reject(string $type, int $documentId, int $level, int $userId, string $motif): array
    {
        $this->assertNotEmpty($motif, 'Le motif de rejet est obligatoire.');

        return $this->runInTransaction(function () use ($type, $documentId, $level, $userId, $motif): array {
            [$table, $document] = $this->lockDocument($type, $documentId);

            if ($document['status'] !== 'SOUMIS') {
                throw new DomainException('Ce document n\'est pas en attente d\'approbation.');
            }

            $version = $type === 'DA' ? 1 : (int) $document['version'];
            $this->assertApproverAllowed($type, $document, $level, $userId);

            $required = $this->requiredLevelsForRow($type, $document);
            $approved = $this->approvedLevels($type, $documentId, $version);
            $next     = ApprovalPolicy::nextLevel($required, $approved);
            if ($next === null) {
                throw new DomainException('Toutes les validations requises sont déjà acquises.');
            }
            if ((int) $level !== $next) {
                throw new DomainException('Niveau d\'approbation non attendu : le niveau ' . $next . ' est attendu.');
            }

            $this->db->table('approval_step')->insert([
                'document_type'    => $type,
                'document_id'      => $documentId,
                'document_version' => $version,
                'level'            => $level,
                'approver_id'      => $userId,
                'decision'         => 'REJETE',
                'motif'            => trim($motif),
                'decided_at'       => $this->now(),
            ]);

            if ($type === 'DA') {
                $this->db->table('purchase_request')->where('id', $documentId)->update([
                    'status'           => 'REJETE',
                    'rejection_reason' => trim($motif),
                ]);
            } else {
                $this->db->table('purchase_order')->where('id', $documentId)->update([
                    'status'           => 'REJETE',
                    'rejection_reason' => trim($motif),
                ]);

                if ((int) $document['version'] > 1) {
                    $poService = new PurchaseOrderService($this->db);
                    $poService->restorePreviousVersion($documentId, $userId, false);
                }
            }

            $this->audit->log('REJET_' . $type, $type === 'DA' ? 'purchase_request' : 'purchase_order', $documentId, null, [
                'level'    => $level,
                'decision' => 'REJETE',
                'motif'    => $motif,
            ], $userId);

            return ['complete' => false];
        });
    }

    /**
     * File d'attente des approbations accessibles à l'utilisateur.
     */
    public function queueForUser(int $userId, array $roles): array
    {
        $queue = [];

        $requests = $this->db->table('purchase_request pr')
            ->select('pr.*, u.full_name AS requester_name, cc.label AS cost_center_label')
            ->join('app_user u', 'u.id = pr.requester_id')
            ->join('cost_center cc', 'cc.id = pr.cost_center_id')
            ->where('pr.status', 'SOUMIS')
            ->orderBy('pr.submitted_at')
            ->get()
            ->getResultArray();

        foreach ($requests as $request) {
            if ((int) $request['requester_id'] === $userId) {
                continue;
            }
            $required = $this->requiredLevelsForRow('DA', $request);
            $approved = $this->approvedLevels('DA', (int) $request['id'], 1);
            $next     = ApprovalPolicy::nextLevel($required, $approved);
            if ($next !== null && in_array('APPROBATEUR_N' . $next, $roles, true)) {
                $queue[] = [
                    'type'           => 'DA',
                    'id'             => (int) $request['id'],
                    'reference'      => $request['reference'],
                    'label'          => $request['need_description'],
                    'requester_name' => $request['requester_name'],
                    'cost_center'    => $request['cost_center_label'],
                    'amount'         => $this->amountForDocument('DA', (int) $request['id']),
                    'next_level'     => $next,
                    'required'       => $required,
                    'approved'       => $approved,
                ];
            }
        }

        $orders = $this->db->table('purchase_order po')
            ->select('po.*, s.name AS supplier_name, u.full_name AS creator_name')
            ->join('supplier s', 's.id = po.supplier_id')
            ->join('app_user u', 'u.id = po.created_by')
            ->where('po.status', 'SOUMIS')
            ->orderBy('po.submitted_at')
            ->get()
            ->getResultArray();

        foreach ($orders as $order) {
            if ((int) $order['created_by'] === $userId) {
                continue;
            }
            $required = $this->requiredLevelsForRow('BC', $order);
            $approved = $this->approvedLevels('BC', (int) $order['id'], (int) $order['version']);
            $next     = ApprovalPolicy::nextLevel($required, $approved);
            if ($next !== null && in_array('APPROBATEUR_N' . $next, $roles, true)) {
                $queue[] = [
                    'type'           => 'BC',
                    'id'             => (int) $order['id'],
                    'reference'      => $order['reference'],
                    'label'          => 'Bon de commande ' . $order['supplier_name'],
                    'requester_name' => $order['creator_name'],
                    'cost_center'    => '—',
                    'amount'         => $this->amountForDocument('BC', (int) $order['id']),
                    'next_level'     => $next,
                    'required'       => $required,
                    'approved'       => $approved,
                ];
            }
        }

        return $queue;
    }

    protected function assertApproverAllowed(string $type, array $document, int $level, int $userId): void
    {
        $creatorId = $type === 'DA' ? (int) $document['requester_id'] : (int) $document['created_by'];
        if ($creatorId === $userId) {
            throw new DomainException('Le créateur du document ne peut pas être son approbateur.');
        }

        $user = $this->userWithRoles($userId);
        if (! $user || ! in_array('APPROBATEUR_N' . $level, $user['roles'], true)) {
            throw new DomainException('Vous n\'avez pas le rôle d\'approbateur de niveau ' . $level . '.');
        }

        $alreadyApproved = $this->db->table('approval_step')
            ->where('document_type', $type)
            ->where('document_id', (int) $document['id'])
            ->where('approver_id', $userId)
            ->where('decision', 'APPROUVE')
            ->countAllResults();
        if ($alreadyApproved > 0) {
            throw new DomainException('Une même personne ne peut pas valider deux niveaux du même document.');
        }
    }

    protected function lockDocument(string $type, int $documentId): array
    {
        if ($type === 'DA') {
            $row = $this->lockRow('purchase_request', $documentId);

            return ['purchase_request', $row];
        }

        $row = $this->lockRow('purchase_order', $documentId);

        return ['purchase_order', $row];
    }

    protected function documentRow(string $type, int $documentId): ?array
    {
        if ($type === 'DA') {
            return $this->db->table('purchase_request')->where('id', $documentId)->get()->getRowArray();
        }

        return $this->db->table('purchase_order')->where('id', $documentId)->get()->getRowArray();
    }
}
