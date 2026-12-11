<?php
$statuses = ['', 'BROUILLON', 'VALIDEE', 'IMPUTEE', 'ANNULEE'];
$current  = $filters['status'] ?? '';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Avoirs fournisseurs</h1>
        <p class="text-muted mb-0">Avoirs créés manuellement ou générés par un retour fournisseur.</p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= achat_url('factures') ?>"><i class="bi bi-arrow-left"></i> Factures</a>
</div>

<form class="card card-body mb-3" method="get" action="<?= achat_url('factures/avoirs') ?>">
    <div class="row g-2 align-items-end">
        <div class="col-md-4">
            <label class="form-label small-label">Statut</label>
            <select class="form-select" name="status">
                <?php foreach ($statuses as $status): ?>
                    <option value="<?= esc($status) ?>" <?= $current === $status ? 'selected' : '' ?>><?= $status === '' ? 'Tous' : esc($status) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <button class="btn btn-outline-dark w-100" type="submit"><i class="bi bi-funnel"></i> Filtrer</button>
        </div>
    </div>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
            <tr><th>Référence</th><th>Fournisseur</th><th>Facture</th><th>Motif</th><th class="text-end">HT</th><th class="text-end">TVA</th><th class="text-end">TTC</th><th>Statut</th><th style="min-width: 180px;">Actions</th></tr>
            </thead>
            <tbody>
            <?php if ($credits === []): ?>
                <tr><td colspan="9" class="text-center text-muted py-4">Aucun avoir.</td></tr>
            <?php endif; ?>
            <?php foreach ($credits as $credit): ?>
                <tr>
                    <td><span class="doc-link"><?= esc($credit['reference']) ?></span></td>
                    <td><?= esc($credit['supplier_name']) ?></td>
                    <td>
                        <?php if (! empty($credit['invoice_id'])): ?>
                            <a class="doc-link" href="<?= achat_url('factures/' . $credit['invoice_id']) ?>"><?= esc($credit['invoice_reference'] ?? ('#' . $credit['invoice_id'])) ?></a>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </td>
                    <td class="text-truncate" style="max-width: 240px;"><?= esc($credit['reason']) ?></td>
                    <td class="text-end"><?= money_fr($credit['amount_ht']) ?></td>
                    <td class="text-end"><?= money_fr($credit['tax_amount']) ?></td>
                    <td class="text-end fw-semibold"><?= money_fr($credit['total_ttc']) ?></td>
                    <td><?= status_badge($credit['status']) ?></td>
                    <td>
                        <?php if ($credit['status'] === 'BROUILLON'): ?>
                            <form method="post" action="<?= achat_url('factures/avoirs/' . $credit['id'] . '/valider') ?>" data-confirm="Valider cet avoir ?">
                                <?= csrf_field() ?>
                                <button class="btn btn-sm btn-success" type="submit"><i class="bi bi-check2"></i> Valider</button>
                            </form>
                        <?php elseif ($credit['status'] === 'VALIDEE'): ?>
                            <form method="post" action="<?= achat_url('factures/avoirs/' . $credit['id'] . '/imputer') ?>" data-confirm="Imputer cet avoir sur sa facture ?">
                                <?= csrf_field() ?>
                                <button class="btn btn-sm btn-primary" type="submit"><i class="bi bi-arrow-down-square"></i> Imputer</button>
                            </form>
                        <?php else: ?>
                            <span class="text-muted small">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
