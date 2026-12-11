<?php

namespace App\Controllers\Achat;

use App\Services\Achat\ApprovalService;

class Approval extends BaseAchatController
{
    public function index()
    {
        $roles = session()->get('roles') ?? [];
        $queue = (new ApprovalService())->queueForUser($this->userId(), $roles);

        return $this->render('approvals/index', [
            'queue' => $queue,
        ], 'File d\'approbation');
    }

    public function approve(string $type, int $id)
    {
        $type  = strtoupper($type);
        $level = (int) $this->request->getPost('level');
        $motif = $this->request->getPost('motif');

        if (! in_array($type, ['DA', 'BC'], true)) {
            return $this->error('Type de document invalide.', 'approbations');
        }

        [$ok, $result] = $this->attempt(fn () => (new ApprovalService())->approve($type, $id, $level, $this->userId(), $motif));

        $target = $type === 'DA' ? 'demandes/' . $id : 'commandes/' . $id;

        if (! $ok) {
            return $this->error((string) $result, $target);
        }

        $message = $result['complete']
            ? 'Document approuvé : toutes les validations requises sont acquises.'
            : 'Niveau ' . $level . ' approuvé. Les niveaux suivants restent à valider.';

        return $this->success($message, $target);
    }

    public function reject(string $type, int $id)
    {
        $type  = strtoupper($type);
        $level = (int) $this->request->getPost('level');
        $motif = (string) $this->request->getPost('motif');

        if (! in_array($type, ['DA', 'BC'], true)) {
            return $this->error('Type de document invalide.', 'approbations');
        }

        [$ok, $result] = $this->attempt(fn () => (new ApprovalService())->reject($type, $id, $level, $this->userId(), $motif));

        $target = $type === 'DA' ? 'demandes/' . $id : 'commandes/' . $id;

        return $ok
            ? $this->success('Document rejeté. Le motif est conservé dans l\'historique.', $target)
            : $this->error((string) $result, $target);
    }
}
