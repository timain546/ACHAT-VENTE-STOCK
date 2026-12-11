<?php $allocated = 0.0; foreach ($payment['allocations'] as $allocation) { $allocated += (float) $allocation['amount']; } ?>
<div class="d-flex flex-wrap justify-content-between align-items-start mb-3 gap-2">
    <div>
        <h1 class="h3 mb-1">Paiement <?= esc($payment['reference']) ?></h1>
        <p class="text-muted mb-0">
            Fournisseur : <strong><?= esc($payment['supplier_name']) ?></strong>
            · Date : <?= date_fr($payment['payment_date']) ?>
            · Mode : <?= esc($payment['method']) ?>
        </p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= achat_url('paiements') ?>"><i class="bi bi-arrow-left"></i> Liste</a>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header">Synthèse</div>
            <div class="card-body">
                <div class="row text-center">
                    <div class="col"><div class="small-label">Montant</div><div class="fs-5 fw-semibold"><?= money_fr($payment['amount']) ?></div></div>
                    <div class="col"><div class="small-label">Affecté</div><div class="fs-5 fw-semibold text-success"><?= money_fr($allocated) ?></div></div>
                    <div class="col"><div class="small-label">Non affecté</div><div class="fs-5 fw-semibold text-warning"><?= money_fr((float) $payment['amount'] - $allocated) ?></div></div>
                </div>
                <hr>
                <div class="row g-2 small">
                    <div class="col-md-6"><span class="small-label">Créé par</span><br><?= esc($payment['creator_name']) ?></div>
                    <div class="col-md-6"><span class="small-label">Créé le</span><br><?= date_fr($payment['created_at'], true) ?></div>
                    <div class="col-12"><span class="small-label">Note</span><br><?= esc($payment['note'] ?: '—') ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">Factures affectées</div>
    <?php if ($payment['allocations'] === []): ?>
        <div class="card-body text-muted">Aucune affectation.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead><tr><th>Facture</th><th>N° fournisseur</th><th class="text-end">TTC facture</th><th>Statut paiement</th><th class="text-end">Montant affecté</th></tr></thead>
                <tbody>
                <?php foreach ($payment['allocations'] as $allocation): ?>
                    <tr>
                        <td><a class="doc-link" href="<?= achat_url('factures/' . $allocation['invoice_id']) ?>"><?= esc($allocation['invoice_reference']) ?></a></td>
                        <td><?= esc($allocation['supplier_invoice_number']) ?></td>
                        <td class="text-end"><?= money_fr($allocation['total_ttc']) ?></td>
                        <td><?= status_badge($allocation['payment_status']) ?></td>
                        <td class="text-end fw-semibold"><?= money_fr($allocation['amount']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr><th colspan="4" class="text-end">Total affecté</th><th class="text-end"><?= money_fr($allocated) ?></th></tr></tfoot>
            </table>
        </div>
    <?php endif; ?>
</div>
