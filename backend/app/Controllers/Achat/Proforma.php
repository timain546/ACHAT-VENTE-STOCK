<?php

namespace App\Controllers\Achat;

use App\Services\Achat\PurchaseRequestService;
use Config\Database;

class Proforma extends BaseAchatController
{
    public function create(int $requestId)
    {
        $db      = Database::connect();
        $request = (new PurchaseRequestService())->find($requestId);
        if (! $request) {
            return $this->error('Demande introuvable.', 'demandes');
        }
        if ($request['status'] !== 'SOUMIS') {
            return $this->error('Les pro-formas ne peuvent être saisies que sur une demande soumise.', 'demandes/' . $requestId);
        }

        return $this->render('proformas/form', [
            'request'   => $request,
            'suppliers' => $db->table('supplier')->where('is_active', true)->orderBy('name')->get()->getResultArray(),
            'taxRates'  => $db->table('tax_rate')->where('is_active', true)->orderBy('rate', 'DESC')->get()->getResultArray(),
        ], 'Saisir une pro-forma — ' . $request['reference']);
    }

    public function store(int $requestId)
    {
        $data = [
            'supplier_id'   => $this->request->getPost('supplier_id'),
            'reference'     => $this->request->getPost('reference'),
            'received_at'   => $this->request->getPost('received_at') ?: date('Y-m-d'),
            'delivery_days' => $this->request->getPost('delivery_days'),
            'quality_note'  => $this->request->getPost('quality_note'),
            'conditions'    => $this->request->getPost('conditions'),
            'lines'         => $this->request->getPost('lines') ?? [],
        ];

        [$ok, $result] = $this->attempt(fn () => (new PurchaseRequestService())->addProforma($requestId, $data, $this->userId()));

        return $ok
            ? $this->success('Pro-forma enregistrée.', 'demandes/' . $requestId)
            : $this->error((string) $result, 'demandes/' . $requestId . '/proformas/creer');
    }

    public function select(int $requestId)
    {
        $proformaId    = (int) $this->request->getPost('proforma_id');
        $justification = $this->request->getPost('justification');

        [$ok, $result] = $this->attempt(fn () => (new PurchaseRequestService())->selectProforma($requestId, $proformaId, $justification, $this->userId()));

        return $ok
            ? $this->success('Pro-forma retenue.', 'demandes/' . $requestId)
            : $this->error((string) $result, 'demandes/' . $requestId);
    }

    public function compare(int $requestId)
    {
        $request = (new PurchaseRequestService())->find($requestId);
        if (! $request) {
            return $this->error('Demande introuvable.', 'demandes');
        }

        return $this->render('proformas/compare', [
            'request' => $request,
        ], 'Comparaison des pro-formas — ' . $request['reference']);
    }
}
