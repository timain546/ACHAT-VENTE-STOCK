<?php

namespace App\Controllers\Achat;

use App\Services\Achat\PurchaseOrderService;
use App\Services\Achat\SupplierReturnService;

class SupplierReturn extends BaseAchatController
{
    public function index()
    {
        return $this->render('returns/index', [
            'returns' => (new SupplierReturnService())->list(),
            'orders'  => array_merge(
                (new PurchaseOrderService())->list(['status' => 'APPROUVE']),
                (new PurchaseOrderService())->list(['status' => 'CLOTURE'])
            ),
        ], 'Retours fournisseurs');
    }

    public function create(int $poId)
    {
        $service = new SupplierReturnService();
        $order   = (new PurchaseOrderService())->find($poId);
        if (! $order) {
            return $this->error('Bon de commande introuvable.', 'retours');
        }
        if (! in_array($order['status'], ['APPROUVE', 'CLOTURE'], true)) {
            return $this->error('Un retour se fait sur un BC approuvé ou clôturé.', 'commandes/' . $poId);
        }

        if ($this->request->is('post')) {
            $lines  = $this->request->getPost('lines') ?? [];
            $reason = (string) $this->request->getPost('reason');
            $receiptId = $this->request->getPost('receipt_id') ? (int) $this->request->getPost('receipt_id') : null;

            [$ok, $result] = $this->attempt(fn () => $service->createDraft($poId, $lines, $reason, $receiptId, $this->userId()));

            return $ok
                ? $this->success('Retour fournisseur créé en brouillon.', 'retours/' . $result)
                : $this->error((string) $result, 'retours/creer/' . $poId);
        }

        return $this->render('returns/form', [
            'order' => $order,
            'lines' => $service->returnableLines($poId),
        ], 'Retour fournisseur — BC ' . $order['reference']);
    }

    public function show(int $id)
    {
        $return = (new SupplierReturnService())->find($id);
        if (! $return) {
            return $this->error('Retour fournisseur introuvable.', 'retours');
        }

        return $this->render('returns/show', ['return' => $return], 'Retour ' . $return['reference']);
    }

    public function validateReturn(int $id)
    {
        [$ok, $result] = $this->attempt(fn () => (new SupplierReturnService())->validate($id, $this->userId()));

        return $ok
            ? $this->success('Retour validé : mouvement de sortie enregistré une seule fois.', 'retours/' . $id)
            : $this->error((string) $result, 'retours/' . $id);
    }
}
