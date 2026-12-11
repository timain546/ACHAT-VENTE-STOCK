<?php $receivable = old('lines', []); ?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Réceptions</h1>
        <p class="text-muted mb-0">Entrées de stock issues des bons de commande approuvés.</p>
    </div>
</div>

<?php if ($orders !== [] && has_role('MAGASINIER')): ?>
<div class="card mb-3">
    <div class="card-header"><i class="bi bi-box-arrow-in-down me-1"></i> BC à réceptionner</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead><tr><th>Référence</th><th>Fournisseur</th><th>Réception</th><th class="text-end">Total TTC</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($orders as $order): ?>
                <tr>
                    <td><a class="doc-link" href="<?= achat_url('commandes/' . $order['id']) ?>"><?= esc($order['reference']) ?></a></td>
                    <td><?= esc($order['supplier_name']) ?></td>
                    <td><?= status_badge($order['reception_status']) ?></td>
                    <td class="text-end"><?= money_fr($order['total_ttc']) ?></td>
                    <td class="text-end"><a class="btn btn-sm btn-success" href="<?= achat_url('receptions/creer/' . $order['id']) ?>">Réceptionner</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">Historique des réceptions</div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th>Référence</th><th>BC</th><th>Fournisseur</th><th>Reçue le</th><th>Statut</th><th>Créée par</th><th></th></tr></thead>
            <tbody>
            <?php if ($receipts === []): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Aucune réception.</td></tr>
            <?php endif; ?>
            <?php foreach ($receipts as $receipt): ?>
                <tr>
                    <td><a class="doc-link" href="<?= achat_url('receptions/' . $receipt['id']) ?>"><?= esc($receipt['reference']) ?></a></td>
                    <td><?= esc($receipt['order_reference']) ?></td>
                    <td><?= esc($receipt['supplier_name']) ?></td>
                    <td><?= date_fr($receipt['received_at'], true) ?></td>
                    <td><?= status_badge($receipt['status']) ?></td>
                    <td><?= esc($receipt['creator_name']) ?></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= achat_url('receptions/' . $receipt['id']) ?>">Ouvrir</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
