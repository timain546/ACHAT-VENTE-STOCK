<?php

namespace App\Controllers\Achat;

use App\Services\Achat\AuditService;
use Config\Database;

class Audit extends BaseAchatController
{
    public function index()
    {
        $filters = [
            'entity_type' => $this->request->getGet('entity_type'),
            'entity_id'   => $this->request->getGet('entity_id'),
            'action'      => $this->request->getGet('action'),
            'user_id'     => $this->request->getGet('user_id'),
        ];

        return $this->render('audit/index', [
            'logs'  => (new AuditService())->list(array_filter($filters)),
            'users' => Database::connect()->table('app_user')->orderBy('username')->get()->getResultArray(),
            'filters' => $filters,
        ], 'Journal d\'audit');
    }
}
