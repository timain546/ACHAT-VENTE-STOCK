<?php

namespace App\Controllers\Achat;

use App\Services\Achat\PurchaseOrderService;
use App\Services\Achat\ReceiptService;

class Receipt extends BaseAchatController
{
    public function index()
    {
        $orderService = new PurchaseOrderService();
        $orders = array_values(array_filter(
            $orderService->list(['status' => 'APPROUVE']),
            static fn (array $order): bool => $order['reception_status'] !== 'TOTAL'
        ));

        return $this->render('receipts/index', [
            'receipts' => (new ReceiptService())->list(),
            'orders'   => $orders,
        ], 'Réceptions');
    }

    public function create(int $poId)
    {
        $service = new ReceiptService();
        $order   = (new PurchaseOrderService())->find($poId);
        if (! $order) {
            return $this->error('Bon de commande introuvable.', 'receptions');
        }
        if ($order['status'] !== 'APPROUVE' || $order['reception_status'] === 'TOTAL') {
            return $this->error('Ce bon de commande ne peut plus être réceptionné.', 'commandes/' . $poId);
        }

        if ($this->request->is('post')) {
            $header = [
                'supplier_bl_number' => $this->request->getPost('supplier_bl_number'),
                'received_at'        => $this->request->getPost('received_at'),
                'notes'              => $this->request->getPost('notes'),
            ];
            $lines = $this->request->getPost('lines') ?? [];

            [$ok, $result] = $this->attempt(fn () => $service->createDraft($poId, $header, $lines, $this->userId()));

            return $ok
                ? $this->success('Réception créée en brouillon.', 'receptions/' . $result)
                : $this->error((string) $result, 'receptions/creer/' . $poId);
        }

        return $this->render('receipts/form', [
            'order' => $order,
            'lines' => $service->poLinesForReceipt($poId),
        ], 'Réception BC ' . $order['reference']);
    }

    public function show(int $id)
    {
        $receipt = (new ReceiptService())->find($id);
        if (! $receipt) {
            return $this->error('Réception introuvable.', 'receptions');
        }

        return $this->render('receipts/show', ['receipt' => $receipt], 'Réception ' . $receipt['reference']);
    }

    public function validateReceipt(int $id)
    {
        [$ok, $result] = $this->attempt(fn () => (new ReceiptService())->validate($id, $this->userId()));

        return $ok
            ? $this->success('Réception validée : les quantités acceptées sont entrées en stock une seule fois.', 'receptions/' . $id)
            : $this->error((string) $result, 'receptions/' . $id);
    }

    public function releaseQuarantine(int $lineId)
    {
        [$ok, $result] = $this->attempt(fn () => (new ReceiptService())->releaseQuarantine($lineId, $this->userId()));

        return $ok
            ? $this->success('Quarantaine libérée : la quantité devient disponible.', 'receptions')
            : $this->error((string) $result, 'receptions');
    }

    public function refuseQuarantine(int $lineId)
    {
        $reason = (string) $this->request->getPost('reason');
        [$ok, $result] = $this->attempt(fn () => (new ReceiptService())->refuseQuarantine($lineId, $reason, $this->userId()));

        return $ok
            ? $this->success('Quarantaine refusée.', 'receptions')
            : $this->error((string) $result, 'receptions');
    }
}
