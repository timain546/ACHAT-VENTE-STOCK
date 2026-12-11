<?php

namespace App\Controllers\Achat;

use App\Services\Achat\ApprovalService;
use App\Services\Achat\PurchaseOrderService;
use App\Services\Achat\PurchaseRequestService;
use Config\Database;

class PurchaseRequest extends BaseAchatController
{
    public function index()
    {
        $db = Database::connect();
        $filters = [
            'status'           => $this->request->getGet('status'),
            'search'           => $this->request->getGet('search'),
            'cost_center_id'   => $this->request->getGet('cost_center_id'),
        ];

        if (! has_role('ACHETEUR', 'FINANCE') && ! $this->isAdmin() && has_role('DEMANDEUR')) {
            $filters['requester_id'] = $this->userId();
        }

        return $this->render('purchase_requests/index', [
            'requests'    => (new PurchaseRequestService())->list($filters),
            'costCenters' => $db->table('cost_center')->orderBy('code')->get()->getResultArray(),
            'filters'     => $filters,
        ], 'Demandes d\'achat');
    }

    public function create()
    {
        $db = Database::connect();

        return $this->render('purchase_requests/form', [
            'request'     => null,
            'costCenters' => $db->table('cost_center')->where('is_active', true)->orderBy('code')->get()->getResultArray(),
            'products'    => $db->table('product')->where('is_active', true)->orderBy('label')->get()->getResultArray(),
        ], 'Nouvelle demande d\'achat');
    }

    public function store()
    {
        $data = [
            'cost_center_id'   => $this->request->getPost('cost_center_id'),
            'need_description' => $this->request->getPost('need_description'),
            'justification'    => $this->request->getPost('justification'),
            'requested_date'   => $this->request->getPost('requested_date'),
            'lines'            => $this->request->getPost('lines') ?? [],
        ];

        [$ok, $result] = $this->attempt(fn () => (new PurchaseRequestService())->create($data, $this->userId()));

        return $ok
            ? $this->success('Demande créée en brouillon.', 'demandes/' . $result)
            : $this->error((string) $result, 'demandes/creer');
    }

    public function show(int $id)
    {
        $service  = new PurchaseRequestService();
        $request  = $service->find($id);
        if (! $request) {
            return $this->error('Demande introuvable.', 'demandes');
        }

        $approval = new ApprovalService();

        return $this->render('purchase_requests/show', [
            'request'      => $request,
            'required'     => in_array($request['status'], ['SOUMIS', 'APPROUVE', 'COMMANDE'], true)
                ? $approval->requiredLevelsForDocument('DA', $id)
                : [],
            'approved'     => $approval->approvedLevels('DA', $id, 1),
            'orders'       => $request['orders'],
        ], 'Demande ' . $request['reference']);
    }

    public function edit(int $id)
    {
        $db      = Database::connect();
        $request = (new PurchaseRequestService())->find($id);
        if (! $request) {
            return $this->error('Demande introuvable.', 'demandes');
        }
        if ($request['status'] !== 'BROUILLON') {
            return $this->error('Seule une demande en brouillon peut être modifiée.', 'demandes/' . $id);
        }

        return $this->render('purchase_requests/form', [
            'request'     => $request,
            'costCenters' => $db->table('cost_center')->where('is_active', true)->orderBy('code')->get()->getResultArray(),
            'products'    => $db->table('product')->where('is_active', true)->orderBy('label')->get()->getResultArray(),
        ], 'Modifier ' . $request['reference']);
    }

    public function update(int $id)
    {
        $data = [
            'cost_center_id'   => $this->request->getPost('cost_center_id'),
            'need_description' => $this->request->getPost('need_description'),
            'justification'    => $this->request->getPost('justification'),
            'requested_date'   => $this->request->getPost('requested_date'),
            'lines'            => $this->request->getPost('lines') ?? [],
        ];

        [$ok, $result] = $this->attempt(fn () => (new PurchaseRequestService())->updateDraft($id, $data, $this->userId()));

        return $ok
            ? $this->success('Demande mise à jour.', 'demandes/' . $id)
            : $this->error((string) $result, 'demandes/' . $id . '/modifier');
    }

    public function submit(int $id)
    {
        [$ok, $result] = $this->attempt(fn () => (new PurchaseRequestService())->submit($id, $this->userId()));

        return $ok
            ? $this->success('Demande soumise pour consultation et approbation.', 'demandes/' . $id)
            : $this->error((string) $result, 'demandes/' . $id);
    }

    public function duplicate(int $id)
    {
        [$ok, $result] = $this->attempt(fn () => (new PurchaseRequestService())->duplicate($id, $this->userId()));

        return $ok
            ? $this->success('Demande dupliquée en brouillon.', 'demandes/' . $result . '/modifier')
            : $this->error((string) $result, 'demandes/' . $id);
    }

    public function cancel(int $id)
    {
        $reason = (string) $this->request->getPost('cancellation_reason');
        [$ok, $result] = $this->attempt(fn () => (new PurchaseRequestService())->cancel($id, $reason, $this->userId()));

        return $ok
            ? $this->success('Demande annulée.', 'demandes/' . $id)
            : $this->error((string) $result, 'demandes/' . $id);
    }

    public function budgetCheck(int $id)
    {
        $note = $this->request->getPost('note');
        [$ok, $result] = $this->attempt(fn () => (new PurchaseRequestService())->budgetCheck($id, $note, $this->userId()));

        if (! $ok) {
            return $this->error((string) $result, 'demandes/' . $id);
        }

        $message = $result['status'] === 'OK'
            ? 'Budget disponible : contrôle enregistré (disponible ' . money_fr($result['available_amount']) . ').'
            : 'Budget insuffisant : disponible ' . money_fr($result['available_amount']) . ' pour ' . money_fr($result['requested_amount']) . ' demandés.';

        return $this->success($message, 'demandes/' . $id);
    }

    protected function isAdmin(): bool
    {
        return in_array('ADMIN', session()->get('roles') ?? [], true);
    }
}
