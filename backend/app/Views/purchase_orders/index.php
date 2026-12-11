<?php
$statuses = ['', 'BROUILLON', 'SOUMIS', 'APPROUVE', 'REJETE', 'CLOTURE', 'ANNULE'];
$receptions = ['', 'NON_RECU', 'PARTIEL', 'TOTAL'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Bons de commande</h1>
        <p class="text-muted mb-0">Engagement fournisseur, avenants et suivi de réception.</p>
    </div>
</div>

<?php if ($approved !== [] && has_role('ACHETEUR')): ?>
<div class="card mb-3">
    <div class="card-header"><i class="bi bi-lightning-charge me-1"></i> Demandes approuvées à commander</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead><tr><th>Référence</th><th>Besoin</th><th>Fournisseur retenu</th><th class="text-end">Total HT</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($approved as $request): ?>
                <tr>
                    <td><a class="doc-link" href="<?= achat_url('demandes/' . $request['id']) ?>"><?= esc($request['reference']) ?></a></td>
                    <td class="text-truncate" style="max-width: 260px;"><?= esc($request['need_description']) ?></td>
                    <td><?= esc($request['supplier_name'] ?? '—') ?></td>
                    <td class="text-end"><?= money_fr($request['total_ht']) ?></td>
                    <td class="text-end"><a class="btn btn-sm btn-success" href="<?= achat_url('commandes/creer/' . $request['id']) ?>">Créer le BC</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<form class="card card-body mb-3" method="get" action="<?= achat_url('commandes') ?>">
    <div class="row g-2 align-items-end">
        <div class="col-md-4">
            <label class="form-label small-label">Statut</label>
            <select class="form-select" name="status">
                <?php foreach ($statuses as $status): ?>
                    <option value="<?= esc($status) ?>" <?= (($filters['status'] ?? '') === $status) ? 'selected' : '' ?>><?= $status === '' ? 'Tous' : esc($status) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label small-label">Réception</label>
            <select class="form-select" name="reception_status">
                <?php foreach ($receptions as $reception): ?>
                    <option value="<?= esc($reception) ?>" <?= (($filters['reception_status'] ?? '') === $reception) ? 'selected' : '' ?>><?= $reception === '' ? 'Toutes' : esc($reception) ?></option>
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
            <thead><tr><th>Référence</th><th>DA</th><th>Fournisseur</th><th>Statut</th><th>Réception</th><th class="text-end">Total TTC</th><th>Version</th><th></th></tr></thead>
            <tbody>
            <?php if ($orders === []): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">Aucun bon de commande.</td></tr>
            <?php endif; ?>
            <?php foreach ($orders as $order): ?>
                <tr>
                    <td><a class="doc-link" href="<?= achat_url('commandes/' . $order['id']) ?>"><?= esc($order['reference']) ?></a></td>
                    <td><a class="doc-link" href="<?= achat_url('demandes/' . $order['purchase_request_id']) ?>"><?= esc($order['request_reference']) ?></a></td>
                    <td><?= esc($order['supplier_name']) ?></td>
                    <td><?= status_badge($order['status']) ?></td>
                    <td><?= status_badge($order['reception_status']) ?></td>
                    <td class="text-end"><?= money_fr($order['total_ttc']) ?></td>
                    <td>v<?= (int) $order['version'] ?></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= achat_url('commandes/' . $order['id']) ?>">Ouvrir</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
