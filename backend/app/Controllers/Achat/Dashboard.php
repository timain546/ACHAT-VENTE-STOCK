<?php

namespace App\Controllers\Achat;

use App\Services\Achat\ApprovalService;
use App\Services\Achat\InvoiceService;
use App\Services\Achat\PaymentService;
use App\Services\Achat\PurchaseOrderService;
use App\Services\Achat\PurchaseRequestService;
use App\Services\Achat\ReceiptService;
use App\Services\Achat\SupplierReturnService;

class Dashboard extends BaseAchatController
{
    public function index()
    {
        $roles = session()->get('roles') ?? [];
        $uid   = $this->userId();

        $data = [
            'roles'     => $roles,
            'queue'     => [],
            'requests'  => [],
            'orders'    => [],
            'invoices'  => [],
            'receipts'  => [],
            'payments'  => [],
            'returns'   => [],
        ];

        $prService  = new PurchaseRequestService();
        $poService  = new PurchaseOrderService();
        $apService  = new ApprovalService();
        $rcService  = new ReceiptService();
        $invService = new InvoiceService();
        $payService = new PaymentService();
        $retService = new SupplierReturnService();

        if (has_role('DEMANDEUR')) {
            $data['requests'] = $prService->list(['requester_id' => $uid]);
        } elseif (has_role('ACHETEUR', 'FINANCE')) {
            $data['requests'] = $prService->list(['status' => 'SOUMIS']);
        }

        if (has_role('ACHETEUR', 'FINANCE', 'MAGASINIER')) {
            $data['orders'] = $poService->list();
        }

        if (has_role('APPROBATEUR_N1', 'APPROBATEUR_N2', 'APPROBATEUR_N3')) {
            $data['queue'] = $apService->queueForUser($uid, $roles);
        }

        if (has_role('MAGASINIER')) {
            $data['receipts'] = $rcService->list(['status' => 'BROUILLON']);
            $data['returns']  = $retService->list(['status' => 'BROUILLON']);
        }

        if (has_role('FINANCE')) {
            $data['invoices'] = $invService->list(['validation_status' => 'BLOQUEE']);
            $data['payments'] = $payService->list();
        }

        return $this->render('dashboard', $data, 'Tableau de bord');
    }
}
