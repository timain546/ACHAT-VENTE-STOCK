<?php

namespace App\Controllers\Achat;

use App\Libraries\Decimal;
use App\Services\Achat\ApprovalService;
use App\Services\Achat\PurchaseOrderService;
use App\Services\Achat\PurchaseRequestService;

class PurchaseOrder extends BaseAchatController
{
    public function index()
    {
        $filters = [
            'status'           => $this->request->getGet('status'),
            'reception_status' => $this->request->getGet('reception_status'),
        ];

        $prService = new PurchaseRequestService();

        return $this->render('purchase_orders/index', [
            'orders'    => (new PurchaseOrderService())->list($filters),
            'approved'  => $prService->list(['status' => 'APPROUVE']),
            'filters'   => $filters,
        ], 'Bons de commande');
    }

    public function create(int $requestId)
    {
        $service = new PurchaseRequestService();
        $request = $service->find($requestId);
        if (! $request) {
            return $this->error('Demande introuvable.', 'commandes');
        }
        if ($request['status'] !== 'APPROUVE') {
            return $this->error('Seule une demande approuvée peut être commandée.', 'demandes/' . $requestId);
        }

        $poService = new PurchaseOrderService();
        $remaining = [];
        $prices    = [];
        foreach ($request['lines'] as $line) {
            $ordered = $poService->orderedQtyForRequestLine((int) $line['id']);
            $reste   = Decimal::sub($line['quantity'], $ordered, Decimal::QTY_SCALE);
            $remaining[(int) $line['id']] = Decimal::isNegative($reste, Decimal::QTY_SCALE) ? '0.000' : $reste;
        }
        foreach ($request['proformas'] as $proforma) {
            if ((int) $proforma['id'] === (int) $request['selected_proforma_id']) {
                foreach ($proforma['lines'] as $line) {
                    $prices[(int) $line['purchase_request_line_id']] = $line;
                }
            }
        }

        if ($this->request->is('post')) {
            $data = [
                'lines'         => $this->request->getPost('lines') ?? [],
                'delivery_days' => $this->request->getPost('delivery_days'),
                'conditions'    => $this->request->getPost('conditions'),
            ];
            [$ok, $result] = $this->attempt(fn () => $poService->createFromRequest($requestId, $data, $this->userId()));

            return $ok
                ? $this->success('Bon de commande créé en brouillon.', 'commandes/' . $result)
                : $this->error((string) $result, 'commandes/creer/' . $requestId);
        }

        return $this->render('purchase_orders/form_create', [
            'request'   => $request,
            'remaining' => $remaining,
            'prices'    => $prices,
        ], 'Créer un BC — ' . $request['reference']);
    }

    public function show(int $id)
    {
        $order = (new PurchaseOrderService())->find($id);
        if (! $order) {
            return $this->error('Bon de commande introuvable.', 'commandes');
        }

        $approval = new ApprovalService();

        return $this->render('purchase_orders/show', [
            'order'    => $order,
            'required' => in_array($order['status'], ['SOUMIS', 'APPROUVE', 'CLOTURE'], true)
                ? $approval->requiredLevelsForDocument('BC', $id)
                : [],
            'approved' => $approval->approvedLevels('BC', $id, (int) $order['version']),
        ], 'BC ' . $order['reference']);
    }

    public function edit(int $id)
    {
        $order = (new PurchaseOrderService())->find($id);
        if (! $order) {
            return $this->error('Bon de commande introuvable.', 'commandes');
        }
        if ($order['status'] !== 'BROUILLON') {
            return $this->error('Seul un BC en brouillon peut être modifié.', 'commandes/' . $id);
        }

        if ($this->request->is('post')) {
            $data = [
                'lines'         => $this->request->getPost('lines') ?? [],
                'delivery_days' => $this->request->getPost('delivery_days'),
                'conditions'    => $this->request->getPost('conditions'),
            ];
            [$ok, $result] = $this->attempt(fn () => (new PurchaseOrderService())->updateDraft($id, $data, $this->userId()));

            return $ok
                ? $this->success('Bon de commande mis à jour.', 'commandes/' . $id)
                : $this->error((string) $result, 'commandes/' . $id . '/modifier');
        }

        return $this->render('purchase_orders/form_edit', ['order' => $order], 'Modifier BC ' . $order['reference']);
    }

    public function submit(int $id)
    {
        [$ok, $result] = $this->attempt(fn () => (new PurchaseOrderService())->submit($id, $this->userId()));

        return $ok
            ? $this->success('Bon de commande soumis pour approbation.', 'commandes/' . $id)
            : $this->error((string) $result, 'commandes/' . $id);
    }

    public function amend(int $id)
    {
        $order = (new PurchaseOrderService())->find($id);
        if (! $order) {
            return $this->error('Bon de commande introuvable.', 'commandes');
        }
        if ($order['status'] !== 'APPROUVE') {
            return $this->error('Un avenant ne peut être créé que sur un BC approuvé.', 'commandes/' . $id);
        }

        if ($this->request->is('post')) {
            $data = [
                'lines'         => $this->request->getPost('lines') ?? [],
                'delivery_days' => $this->request->getPost('delivery_days'),
                'conditions'    => $this->request->getPost('conditions'),
            ];
            $reason = (string) $this->request->getPost('reason');
            [$ok, $result] = $this->attempt(fn () => (new PurchaseOrderService())->amend($id, $data, $reason, $this->userId()));

            if (! $ok) {
                return $this->error((string) $result, 'commandes/' . $id . '/avenant');
            }

            $message = $result['requires_approval']
                ? 'Avenant enregistré (version ' . $result['version'] . ') : une nouvelle validation est nécessaire.'
                : 'Avenant enregistré (version ' . $result['version'] . ') : aucune augmentation, pas de nouvelle validation.';

            return $this->success($message, 'commandes/' . $id);
        }

        return $this->render('purchase_orders/form_amend', ['order' => $order], 'Avenant BC ' . $order['reference']);
    }

    public function close(int $id)
    {
        $reason = $this->request->getPost('reason');
        [$ok, $result] = $this->attempt(fn () => (new PurchaseOrderService())->close($id, $reason, $this->userId()));

        return $ok
            ? $this->success('Bon de commande clôturé.', 'commandes/' . $id)
            : $this->error((string) $result, 'commandes/' . $id);
    }

    public function cancel(int $id)
    {
        $reason = (string) $this->request->getPost('reason');
        [$ok, $result] = $this->attempt(fn () => (new PurchaseOrderService())->cancel($id, $reason, $this->userId()));

        return $ok
            ? $this->success('Bon de commande annulé.', 'commandes/' . $id)
            : $this->error((string) $result, 'commandes/' . $id);
    }
}
