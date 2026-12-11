<?php

namespace App\Controllers\Achat;

use App\Services\Achat\InvoiceService;
use App\Services\Achat\PaymentService;
use Config\Database;

class Payment extends BaseAchatController
{
    public function index()
    {
        return $this->render('payments/index', [
            'payments'  => (new PaymentService())->list(),
            'suppliers' => Database::connect()->table('supplier')->where('is_active', true)->orderBy('name')->get()->getResultArray(),
        ], 'Paiements');
    }

    public function create()
    {
        $db        = Database::connect();
        $service   = new PaymentService();
        $suppliers = $db->table('supplier')->where('is_active', true)->orderBy('name')->get()->getResultArray();
        $supplierId = (int) ($this->request->getGet('supplier_id') ?? $this->request->getPost('supplier_id') ?? 0);
        $invoices   = $supplierId > 0 ? (new InvoiceService())->payableInvoices($supplierId) : [];

        if ($this->request->is('post')) {
            $data = [
                'supplier_id'  => $supplierId,
                'payment_date' => $this->request->getPost('payment_date'),
                'amount'       => $this->request->getPost('amount'),
                'method'       => $this->request->getPost('method'),
                'note'         => $this->request->getPost('note'),
            ];
            $allocations = $this->request->getPost('allocations') ?? [];

            [$ok, $result] = $this->attempt(fn () => $service->create($data, $allocations, $this->userId()));

            return $ok
                ? $this->success('Paiement enregistré et affecté aux factures.', 'paiements/' . $result)
                : $this->error((string) $result, 'paiements/creer?supplier_id=' . $supplierId);
        }

        return $this->render('payments/form', [
            'suppliers'  => $suppliers,
            'supplierId' => $supplierId,
            'invoices'   => $invoices,
        ], 'Nouveau paiement');
    }

    public function show(int $id)
    {
        $payment = (new PaymentService())->find($id);
        if (! $payment) {
            return $this->error('Paiement introuvable.', 'paiements');
        }

        return $this->render('payments/show', ['payment' => $payment], 'Paiement ' . $payment['reference']);
    }
}
