<?php

namespace App\Controllers\Achat;

use App\Libraries\Decimal;
use App\Services\Achat\InvoiceService;
use App\Services\Achat\PurchaseOrderService;
use Config\Database;

class Invoice extends BaseAchatController
{
    public function index()
    {
        return $this->render('invoices/index', [
            'invoices' => (new InvoiceService())->list(),
            'orders'   => array_merge(
                (new PurchaseOrderService())->list(['status' => 'APPROUVE']),
                (new PurchaseOrderService())->list(['status' => 'CLOTURE'])
            ),
        ], 'Factures fournisseurs');
    }

    public function create(int $poId)
    {
        $service = new InvoiceService();
        $order   = (new PurchaseOrderService())->find($poId);
        if (! $order) {
            return $this->error('Bon de commande introuvable.', 'factures');
        }

        $billable = [];
        foreach ($order['lines'] as $line) {
            $qty = Decimal::sub($line['received_accepted_qty'], $line['returned_qty'], Decimal::QTY_SCALE);
            $qty = Decimal::sub($qty, $line['invoiced_qty'], Decimal::QTY_SCALE);
            $billable[(int) $line['id']] = Decimal::isNegative($qty, Decimal::QTY_SCALE) ? '0.000' : $qty;
        }

        if ($this->request->is('post')) {
            $data = [
                'supplier_id'             => $order['supplier_id'],
                'purchase_order_id'       => $poId,
                'supplier_invoice_number' => $this->request->getPost('supplier_invoice_number'),
                'invoice_date'            => $this->request->getPost('invoice_date'),
                'due_date'                => $this->request->getPost('due_date'),
                'lines'                   => $this->request->getPost('lines') ?? [],
            ];
            [$ok, $result] = $this->attempt(fn () => $service->create($data, $data['lines'], $this->userId()));

            if (! $ok) {
                return $this->error((string) $result, 'factures/creer/' . $poId);
            }

            $message = $result['match']['ok']
                ? 'Facture enregistrée et rapprochement conforme. Elle peut être validée.'
                : 'Facture enregistrée mais bloquée par le rapprochement : ' . $result['match']['block_reason'];

            return $this->success($message, 'factures/' . $result['id']);
        }

        return $this->render('invoices/form_create', [
            'order'    => $order,
            'billable' => $billable,
        ], 'Saisir une facture — BC ' . $order['reference']);
    }

    public function show(int $id)
    {
        $invoice = (new InvoiceService())->find($id);
        if (! $invoice) {
            return $this->error('Facture introuvable.', 'factures');
        }

        return $this->render('invoices/show', [
            'invoice' => $invoice,
        ], 'Facture ' . $invoice['reference']);
    }

    public function edit(int $id)
    {
        $service = new InvoiceService();
        $invoice = $service->find($id);
        if (! $invoice) {
            return $this->error('Facture introuvable.', 'factures');
        }
        if (! in_array($invoice['validation_status'], ['BROUILLON', 'BLOQUEE'], true)) {
            return $this->error('Cette facture n\'est plus modifiable.', 'factures/' . $id);
        }

        if ($this->request->is('post')) {
            $data = [
                'supplier_invoice_number' => $this->request->getPost('supplier_invoice_number'),
                'invoice_date'            => $this->request->getPost('invoice_date'),
                'due_date'                => $this->request->getPost('due_date'),
                'lines'                   => $this->request->getPost('lines') ?? [],
            ];
            [$ok, $result] = $this->attempt(fn () => $service->update($id, $data, $data['lines'], $this->userId()));

            if (! $ok) {
                return $this->error((string) $result, 'factures/' . $id . '/modifier');
            }

            $message = $result['match']['ok']
                ? 'Facture mise à jour : rapprochement conforme.'
                : 'Facture mise à jour mais toujours bloquée : ' . $result['match']['block_reason'];

            return $this->success($message, 'factures/' . $id);
        }

        return $this->render('invoices/form_edit', ['invoice' => $invoice], 'Modifier la facture ' . $invoice['reference']);
    }

    public function validateInvoice(int $id)
    {
        [$ok, $result] = $this->attempt(fn () => (new InvoiceService())->validate($id, $this->userId()));

        if (! $ok) {
            return $this->error((string) $result, 'factures/' . $id);
        }

        return $result['ok']
            ? $this->success($result['message'], 'factures/' . $id)
            : $this->error($result['message'], 'factures/' . $id);
    }

    public function exception(int $id)
    {
        $motif = (string) $this->request->getPost('exception_reason');
        [$ok, $result] = $this->attempt(fn () => (new InvoiceService())->authorizeException($id, $this->userId(), $motif));

        return $ok
            ? $this->success('Exception motivée autorisée : la facture est validée.', 'factures/' . $id)
            : $this->error((string) $result, 'factures/' . $id);
    }

    public function reject(int $id)
    {
        $motif = (string) $this->request->getPost('rejection_reason');
        [$ok, $result] = $this->attempt(fn () => (new InvoiceService())->reject($id, $this->userId(), $motif));

        return $ok
            ? $this->success('Facture rejetée.', 'factures/' . $id)
            : $this->error((string) $result, 'factures/' . $id);
    }

    public function cancel(int $id)
    {
        $motif = (string) $this->request->getPost('cancellation_reason');
        [$ok, $result] = $this->attempt(fn () => (new InvoiceService())->cancel($id, $this->userId(), $motif));

        return $ok
            ? $this->success('Facture annulée.', 'factures/' . $id)
            : $this->error((string) $result, 'factures/' . $id);
    }

    public function createCreditNote(int $invoiceId)
    {
        $invoice = (new InvoiceService())->find($invoiceId);
        if (! $invoice) {
            return $this->error('Facture introuvable.', 'factures');
        }

        $data = [
            'supplier_id'       => $invoice['supplier_id'],
            'invoice_id'        => $invoiceId,
            'purchase_order_id' => $invoice['purchase_order_id'],
            'amount_ht'         => $this->request->getPost('amount_ht'),
            'tax_rate'          => $this->request->getPost('tax_rate') ?: '20',
            'reason'            => $this->request->getPost('reason'),
        ];

        [$ok, $result] = $this->attempt(fn () => (new InvoiceService())->createCreditNote($data, $this->userId()));

        return $ok
            ? $this->success('Avoir créé (brouillon).', 'factures/' . $invoiceId)
            : $this->error((string) $result, 'factures/' . $invoiceId);
    }

    public function credits()
    {
        return $this->render('invoices/credits', [
            'credits' => (new InvoiceService())->credits(),
        ], 'Avoirs fournisseurs');
    }

    public function validateCredit(int $id)
    {
        [$ok, $result] = $this->attempt(fn () => (new InvoiceService())->validateCreditNote($id, $this->userId()));

        return $ok
            ? $this->success('Avoir validé.', 'factures/avoirs')
            : $this->error((string) $result, 'factures/avoirs');
    }

    public function imputeCredit(int $id)
    {
        [$ok, $result] = $this->attempt(fn () => (new InvoiceService())->imputeCreditNote($id, $this->userId()));

        if (! $ok) {
            return $this->error((string) $result, 'factures/avoirs');
        }

        return $result['ok']
            ? $this->success($result['message'], 'factures/avoirs')
            : $this->error($result['message'], 'factures/avoirs');
    }
}
