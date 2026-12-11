<?php $total = 0.0; foreach ($payments as $payment) { $total += (float) $payment['amount']; } ?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Paiements</h1>
        <p class="text-muted mb-0">Paiements fournisseurs et affectation aux factures validées.</p>
    </div>
    <a class="btn btn-primary" href="<?= achat_url('paiements/creer') ?>"><i class="bi bi-plus-lg"></i> Nouveau paiement</a>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th>Référence</th><th>Fournisseur</th><th>Date</th><th>Mode</th><th class="text-end">Montant</th><th class="text-end">Affecté</th><th class="text-end">Non affecté</th><th>Créé par</th><th></th></tr></thead>
            <tbody>
            <?php if ($payments === []): ?>
                <tr><td colspan="9" class="text-center text-muted py-4">Aucun paiement.</td></tr>
            <?php endif; ?>
            <?php foreach ($payments as $payment): ?>
                <?php $unallocated = (float) $payment['amount'] - (float) $payment['allocated_total']; ?>
                <tr>
                    <td><a class="doc-link" href="<?= achat_url('paiements/' . $payment['id']) ?>"><?= esc($payment['reference']) ?></a></td>
                    <td><?= esc($payment['supplier_name']) ?></td>
                    <td><?= date_fr($payment['payment_date']) ?></td>
                    <td><?= esc($payment['method']) ?></td>
                    <td class="text-end"><?= money_fr($payment['amount']) ?></td>
                    <td class="text-end"><?= money_fr($payment['allocated_total']) ?></td>
                    <td class="text-end <?= $unallocated > 0 ? 'text-warning fw-semibold' : '' ?>"><?= money_fr($unallocated) ?></td>
                    <td><?= esc($payment['creator_name']) ?></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= achat_url('paiements/' . $payment['id']) ?>">Ouvrir</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><th colspan="4" class="text-end">Total</th><th class="text-end"><?= money_fr($total) ?></th><th colspan="4"></th></tr></tfoot>
        </table>
    </div>
</div>
